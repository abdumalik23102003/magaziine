<?php

namespace App\Services\Couriers;

use App\Enums\CourierTransactionType;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\User;
use App\Services\Reporting\AuditLogger;
use App\Support\Money;
use App\Support\Staff;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Smena qabuli: kuryer smenani yopgach, kassir topshirilgan naqdni kiritadi.
 * Farq = yig'ilgan - topshirilgan (musbat: kam topshirdi). Farq qarzda o'zi qoladi:
 * collect to'liq yoziladi, handover esa faqat topshirilgan summaga.
 */
class ShiftSettlement
{
    public function __construct(private CourierLedger $ledger, private AuditLogger $audit) {}

    /** Yopilgan, puli bor, hali qabul qilinmagan smenalar. @return Collection<int, CourierShift> */
    public function pending(): Collection
    {
        return CourierShift::query()
            ->with('courier.user:id,name')
            ->whereNotNull('ended_at')
            ->whereNull('closed_by')
            ->where('cash_collected', '>', 0)
            ->orderBy('ended_at')
            ->get();
    }

    public function settle(CourierShift $shift, string|int|float $handed, User $actor, ?string $note = null): CourierShift
    {
        if (! Staff::isModerator($actor) || ! $actor->is_active) {
            $this->fail('forbidden');
        }

        $handedCents = Money::cents($handed);
        if ($handedCents < 0) {
            $this->fail('amount_negative');
        }

        $note = $note !== null ? trim($note) : null;

        return DB::transaction(function () use ($shift, $handedCents, $actor, $note): CourierShift {
            $locked = CourierShift::query()->whereKey($shift->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->ended_at === null) {
                $this->fail('shift_open');
            }

            if ($locked->closed_by !== null) {
                $this->fail('shift_settled');
            }

            $difference = Money::cents($locked->cash_collected) - $handedCents;

            if ($difference !== 0 && ($note === null || $note === '')) {
                $this->fail('difference_note');
            }

            if ($handedCents > 0) {
                $courier = Courier::withTrashed()->findOrFail($locked->courier_id);
                $this->ledger->record($courier, CourierTransactionType::Handover, Money::format($handedCents), $note, $actor, null, $locked);
            }

            $locked->forceFill([
                'cash_handed' => Money::format($handedCents),
                'difference' => Money::format($difference),
                'closed_by' => $actor->getKey(),
            ])->save();

            $this->audit->record('courier.shift_settled', $locked, null, [
                'collected' => (string) $locked->cash_collected,
                'handed' => Money::format($handedCents),
                'difference' => Money::format($difference),
                'note' => $note,
            ], $actor);

            return $locked->refresh();
        });
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['shift' => (string) __('courier_account.error.'.$key)]);
    }
}
