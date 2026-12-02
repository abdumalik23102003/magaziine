<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Support\LocalDay;
use Illuminate\Database\Eloquent\Builder;

/**
 * Kassa ro'yxati: tab (faol / tasdiq kutmoqda / yangi), qidiruv (raqam, ism, telefon)
 * va filtrlar: holat, kuryer, sana oralig'i (do'kon vaqti bilan). Holat filtri tabning holat shartini almashtiradi.
 */
trait FiltersCashierOrders
{
    public string $tab = 'active';

    public string $search = '';

    /** Bo'sh = hammasi, aks holda OrderStatus qiymati. */
    public string $statusFilter = '';

    /** Bo'sh = hammasi, "none" = kuryersiz, aks holda kuryer ID. */
    public string $courierFilter = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['active', 'awaiting', 'new'], true) ? $tab : 'active';
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->statusFilter = '';
        $this->courierFilter = '';
        $this->dateFrom = '';
        $this->dateTo = '';
    }

    public function hasFilters(): bool
    {
        return trim($this->search) !== '' || $this->statusFilter !== '' || $this->courierFilter !== ''
            || $this->dateFrom !== '' || $this->dateTo !== '';
    }

    /** @return array<string, string> */
    public function statusOptions(): array
    {
        $options = [];

        foreach (OrderStatus::cases() as $status) {
            $options[$status->value] = $status->getLabel();
        }

        return $options;
    }

    /** @return array<int, string> */
    public function filterCouriers(): array
    {
        return Courier::query()->with('user:id,name')->get()
            ->mapWithKeys(fn (Courier $courier): array => [$courier->id => $courier->user?->name ?? '#'.$courier->id])
            ->sort()
            ->all();
    }

    protected function applyFilters(Builder $query): void
    {
        $status = OrderStatus::tryFrom($this->statusFilter);

        if ($status !== null) {
            $query->where('status', $status->value);
        } else {
            match ($this->tab) {
                'awaiting' => $query
                    ->where('status', OrderStatus::Delivered->value)
                    ->where('payment_status', PaymentStatus::Collected->value),
                'new' => $query->where('status', OrderStatus::Pending->value),
                default => $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value]),
            };
        }

        if ($this->courierFilter === 'none') {
            $query->whereNull('courier_id');
        } elseif (ctype_digit($this->courierFilter)) {
            $query->where('courier_id', (int) $this->courierFilter);
        }

        $from = $this->validDay($this->dateFrom);
        $to = $this->validDay($this->dateTo);

        if ($from !== null) {
            $query->where('created_at', '>=', LocalDay::between($from, $from)[0]);
        }

        if ($to !== null) {
            $query->where('created_at', '<=', LocalDay::between($to, $to)[1]);
        }

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $digits = preg_replace('/\D+/', '', $term) ?? '';

            $query->where(function (Builder $inner) use ($like, $digits): void {
                $inner->where('customer_name', 'like', $like)->orWhere('phone', 'like', $like);

                if ($digits !== '') {
                    $inner->orWhere('phone', 'like', '%'.$digits.'%');

                    if (strlen($digits) <= 9) {
                        $inner->orWhere('id', (int) $digits);
                    }
                }
            });
        }

        $query->latest('id');
    }

    /** "YYYY-MM-DD" bo'lsa va haqiqiy sana bo'lsa o'zi, aks holda null. */
    private function validDay(string $value): ?string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
