<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\OrderStatus;
use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use App\Filament\Resources\Orders\Actions\EtaActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Services\Orders\OrderStateMachine;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditOrder extends EditRecord
{
    use TranslatesPageLabels;

    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        $refresh = fn ($livewire) => $livewire->refreshFormData(['status']);

        return [
            CourierAssignActions::assign()->after($refresh),
            CourierAssignActions::unassign()->after($refresh),
            EtaActions::change(),
            Action::make('open360')
                ->label(__('Order 360'))
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn (): string => OrderResource::getUrl('360', ['record' => $this->getRecord()])),
        ];
    }

    /** Holat faqat OrderStateMachine orqali o'zgaradi: tarix, ombor qoldig'i (bekor qilinsa) va xabarlar bir joyda. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $target = ($data['status'] ?? null) instanceof OrderStatus
            ? $data['status']
            : OrderStatus::tryFrom((string) ($data['status'] ?? ''));
        unset($data['status']);

        if ($data !== []) {
            $record->update($data);
        }

        if ($target !== null && $record->status !== $target) {
            try {
                app(OrderStateMachine::class)->transition($record, $target, auth()->user(), 'staff', null, force: true);
            } catch (ValidationException $e) {
                Notification::make()->danger()->title(__((string) collect($e->errors())->flatten()->first()))->send();
                $this->halt();
            }
        }

        return $record;
    }
}
