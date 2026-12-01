#!/usr/bin/env bash
# kuryer-f1-t3-holat-mashinasi.sh  |  FAZA 1, T1.3: OrderStateMachine
# Loyiha ildizida:  bash kuryer-f1-t3-holat-mashinasi.sh   (avval T1.1 va T1.2)
# Nima qiladi: holatni o'zgartirishning yagona yo'li (ruxsat etilgan o'tishlar, qulf, tarix, bekor qilishda ombor qoldig'i),
# admin paneldagi buyurtma tahriri shu orqali ishlaydi, mijoz bekor qilish/tahrirlash kuryer olguncha ochiladi.
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
[ -f app/Observers/OrderStatusLogObserver.php ] || { echo "Xato: avval T1.1 va T1.2 skriptlarini ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f1t3"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/4 OrderStateMachine servisi"
cat > app/Services/OrderStateMachine.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\OrderStatusContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Buyurtma holatini o'zgartirishning yagona to'g'ri yo'li: ruxsat etilgan o'tishlar, qatorga qulf va tarix.
 * Bekor qilishda ombor qoldig'i qaytariladi (yetkazilmagan buyurtma ham: tovar qaytib keladi).
 */
class OrderStateMachine
{
    /** @return list<OrderStatus> */
    public function allowed(OrderStatus $from): array
    {
        return match ($from) {
            OrderStatus::Pending => [OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Cancelled],
            OrderStatus::Confirmed => [OrderStatus::Preparing, OrderStatus::Cancelled],
            OrderStatus::Preparing => [OrderStatus::Ready, OrderStatus::Cancelled],
            OrderStatus::Ready => [OrderStatus::Assigned, OrderStatus::Cancelled],
            OrderStatus::Assigned => [OrderStatus::OnTheWay, OrderStatus::Ready, OrderStatus::Cancelled],
            OrderStatus::OnTheWay => [OrderStatus::Arrived, OrderStatus::Delivered, OrderStatus::Failed],
            OrderStatus::Arrived => [OrderStatus::OnTheWay, OrderStatus::Delivered, OrderStatus::Failed],
            OrderStatus::Delivered => [OrderStatus::Completed],
            OrderStatus::Failed => [OrderStatus::Ready, OrderStatus::Cancelled],
            OrderStatus::Completed, OrderStatus::Cancelled => [],
        };
    }

    /** $force (faqat xodim): ketma-ketlikni o'tkazib yuborish mumkin, lekin yakuniy holatdan chiqib bo'lmaydi. */
    public function can(OrderStatus $from, OrderStatus $to, bool $force = false): bool
    {
        if ($from === $to || $from->isFinal()) {
            return false;
        }

        // Topshirilgan buyurtmani bekor qilib bo'lmaydi: tovar mijozda.
        if ($to === OrderStatus::Cancelled && $from === OrderStatus::Delivered) {
            return false;
        }

        return $force || in_array($to, $this->allowed($from), true);
    }

    /**
     * @param  string|null  $actorType  customer | courier | staff | system (bo'sh bo'lsa aktordan taxmin qilinadi)
     *
     * @throws ValidationException
     */
    public function transition(Order $order, OrderStatus $to, ?User $actor = null, ?string $actorType = null, ?string $note = null, bool $force = false): Order
    {
        $type = $actorType ?? match (true) {
            $actor === null => 'system',
            $actor->isStaff() => 'staff',
            default => 'customer',
        };

        DB::transaction(function () use ($order, $to, $actor, $type, $note, $force): void {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from === $to) {
                return;
            }

            if (! $this->can($from, $to, $force)) {
                throw ValidationException::withMessages([
                    'status' => "Order {$locked->number} cannot change from \"{$from->label()}\" to \"{$to->label()}\".",
                ]);
            }

            OrderStatusContext::run($actor, $type, $note, function () use ($locked, $to): void {
                if ($to === OrderStatus::Cancelled) {
                    $locked->cancel();

                    return;
                }

                $locked->update(['status' => $to]);
            });
        });

        return $order->refresh();
    }
}
EOF
echo "  yozildi: app/Services/OrderStateMachine.php"

echo ">> 2/4 Order modeli va OrderService"
bk app/Models/Order.php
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

O = 'app/Models/Order.php'
patch(O, "return $this->status === OrderStatus::Pending;", "return $this->status->isCustomerEditable();", "mijoz bekor qilishi kuryer olguncha", "isCustomerEditable()")
patch(
    O,
    "in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Completed], true)",
    "in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Completed, OrderStatus::Delivered], true)",
    "topshirilgan buyurtma bekor bo'lmaydi",
    "OrderStatus::Completed, OrderStatus::Delivered]",
)
S = 'app/Services/OrderService.php'
patch(S, "if ($locked->status !== OrderStatus::Pending) {", "if (! $locked->status->isCustomerEditable()) {", "tahrirlash kuryer olguncha", "$locked->status->isCustomerEditable()")
PY

echo ">> 3/4 Admin panel: buyurtma tahriri mashina orqali"
bk app/Filament/Resources/Orders/Pages/EditOrder.php
cat > app/Filament/Resources/Orders/Pages/EditOrder.php <<'EOF'
<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Services\OrderStateMachine;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    /** Holat faqat OrderStateMachine orqali o'zgaradi: tarix, ombor qoldig'i (bekor qilinsa) va xabarlar bir joyda. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $target = OrderStatus::tryFrom((string) ($data['status'] ?? ''));
        unset($data['status']);

        if ($data !== []) {
            $record->update($data);
        }

        if ($target !== null && $record->status !== $target) {
            try {
                app(OrderStateMachine::class)->transition($record, $target, auth()->user(), 'staff', null, force: true);
            } catch (ValidationException $e) {
                Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();
                $this->halt();
            }
        }

        return $record;
    }
}
EOF
echo "  yozildi: app/Filament/Resources/Orders/Pages/EditOrder.php"

echo ">> 4/4 Admin forma: yakunlangan buyurtma holati qulflanadi"
bk app/Filament/Resources/Orders/Schemas/OrderForm.php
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

F = 'app/Filament/Resources/Orders/Schemas/OrderForm.php'
patch(F, "$record?->status === OrderStatus::Cancelled)", "$record?->status?->isFinal() === true)", "final holat qulfi", "isFinal() === true")
patch(F, "Bekor qilingan buyurtmani qayta ochib bo\\'lmaydi.", "Bekor qilingan yoki yakunlangan buyurtmani qayta ochib bo\\'lmaydi.", "yordam matni", "Bekor qilingan yoki yakunlangan")
PY

cat <<'DONE'

==================== T1.3 TAYYOR ====================
Zaxira: storage/app/script-backups/<vaqt>-f1t3
Keyingi buyruq:
  ./vendor/bin/sail artisan test
Qo'lda tekshirish: /admin/orders da buyurtmani oching, holatni "Confirmed" ga o'zgartiring,
"Completed" bo'lgan buyurtmada holat maydoni qulflangan bo'lishi kerak.
Xato chiqsa, shu qismini chatga yuboring. Yaxshi bo'lsa: T1.4 (yangi ustunlar) keladi.
=====================================================
DONE
