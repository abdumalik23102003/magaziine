<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;

/** Kassa ro'yxati: tab (faol / tasdiq kutmoqda / yangi) va qidiruv (raqam, ism, telefon). */
trait FiltersCashierOrders
{
    public string $tab = 'active';

    public string $search = '';

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['active', 'awaiting', 'new'], true) ? $tab : 'active';
    }

    protected function applyFilters(Builder $query): void
    {
        match ($this->tab) {
            'awaiting' => $query
                ->where('status', OrderStatus::Delivered->value)
                ->where('payment_status', PaymentStatus::Collected->value),
            'new' => $query->where('status', OrderStatus::Pending->value),
            default => $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value]),
        };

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
}
