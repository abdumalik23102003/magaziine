<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Pages\Concerns\ManagesCourierMoney;
use App\Models\Courier;
use App\Services\Couriers\CourierBalances;
use App\Services\Couriers\CourierLedger;
use App\Support\Staff;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/** Kuryer hisobi: qarz, ish haqi qoldig'i, bugungi daromad; qo'lda bonus/jarima/to'lov/tuzatish (admin). */
class CourierAccounts extends Page
{
    use ManagesCourierMoney;
    use TranslatesPageLabels;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-wallet';

    protected static ?string $navigationLabel = 'Kuryer hisobi';

    protected static ?string $title = 'Kuryer hisobi';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'courier-accounts';

    protected string $view = 'filament.pages.courier-accounts';

    public string $search = '';

    public ?int $openId = null;

    public static function canAccess(): bool
    {
        return Staff::isModerator(auth()->user()) && (bool) auth()->user()?->is_active;
    }

    public function toggleHistory(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
    }

    /** Qatorlar: courier + debt/balance/today. @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function rows(): Collection
    {
        $query = Courier::query()->with('user:id,name');

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($inner) => $inner->where('phone', 'like', $like)->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)));
        }

        $couriers = $query->orderByDesc('on_shift')->orderBy('id')->limit(200)->get();
        $balances = app(CourierBalances::class)->forCouriers($couriers);

        return $couriers->map(fn (Courier $courier): array => ['courier' => $courier] + ($balances[$courier->id] ?? ['debt' => '0.00', 'balance' => '0.00', 'today' => '0.00']));
    }

    #[Computed]
    public function history(): Collection
    {
        if ($this->openId === null) {
            return collect();
        }

        $courier = Courier::withTrashed()->find($this->openId);

        return $courier ? app(CourierLedger::class)->history($courier, 15) : collect();
    }

    public function isAdmin(): bool
    {
        return Staff::isAdmin(auth()->user());
    }

    protected function afterMoney(): void
    {
        unset($this->rows, $this->history);
    }
}
