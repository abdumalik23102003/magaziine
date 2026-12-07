<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use App\Filament\Resources\Orders\Actions\EtaActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\Concerns\EditsOrder360;
use App\Services\Orders\OrderHistory;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Order 360: buyurtma, mijoz, kuryer, manzil (pin), mahsulotlar, narxlar, to'lov va tarix bir ekranda.
 * Support xodimi mijoz telefon qilganda shu yerdan hamma narsani o'zgartiradi (sabab bilan, OrderEditor orqali).
 */
class Order360 extends ViewRecord
{
    use EditsOrder360;

    protected static string $resource = OrderResource::class;

    protected string $view = 'filament.resources.orders.order-360';

    /** ViewRecord shakl to'ldirishini o'tkazib yuboramiz: sahifa o'z ko'rinishini chizadi. */
    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->authorizeAccess();
    }

    public function getTitle(): string|Htmlable
    {
        return __('Order 360').' · '.$this->getRecord()->number;
    }

    protected function getHeaderActions(): array
    {
        $refresh = fn ($livewire) => $livewire->refreshRecord();

        return [
            CourierAssignActions::assign()->after($refresh),
            CourierAssignActions::unassign()->after($refresh),
            EtaActions::change()->after($refresh),
        ];
    }

    /** Buyurtma qatorlari (har safar bazadan: o'zgargandan keyin eskirgan bo'lmasin). */
    #[Computed]
    public function lines(): Collection
    {
        return $this->getRecord()->items()->with('variant:id,product_id')->orderBy('id')->get();
    }

    /** Holat, tarkib va pul voqealari birlashgan tarix. */
    #[Computed]
    public function history(): Collection
    {
        return app(OrderHistory::class)->for($this->getRecord());
    }
}
