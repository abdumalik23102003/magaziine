<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Filament\Resources\Couriers\CourierResource;
use App\Services\Couriers\CourierService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCourier extends EditRecord
{
    use TranslatesPageLabels;

    protected static string $resource = CourierResource::class;

    /** Saqlash servis orqali: lock va audit bilan. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(CourierService::class)->update($record, $data, auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(__((string) collect($e->errors())->flatten()->first()))->send();
            $this->halt();
        }

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
