<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Courier;
use App\Models\Order;
use App\Services\Couriers\OrderAssignmentService;
use App\Support\CourierState;
use App\Support\Help;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/** Buyurtmaga kuryer biriktirish tugmalari. Ko'rinish ham, bajarish ham OrderPolicy orqali. */
class CourierAssignActions
{
    public static function assign(): Action
    {
        return Action::make('assignCourier')
            ->tooltip(Help::tip('order.assign'))
            ->label(fn (?Order $record): string => $record?->courier_id ? __('Kuryerni almashtirish') : __('Kuryer biriktirish'))
            ->icon('heroicon-o-truck')
            ->color('primary')
            ->modalHeading(fn (?Order $record): string => __('Kuryer: :number', ['number' => $record?->number ?? '']))
            ->schema([
                Select::make('courier_id')
                    ->label(__('Smenadagi kuryer'))
                    ->options(fn (?Order $record): array => self::courierOptions($record?->apartment_id))
                    ->helperText(__("Faqat smenada va pauzada bo'lmagan faol kuryerlar. Qavsda qo'lidagi buyurtmalar soni."))
                    ->hintIcon(Heroicon::QuestionMarkCircle, tooltip: Help::tip('order.assign'))
                    ->required(),
                TextInput::make('reason')
                    ->label(__('Sabab'))
                    ->hintIcon(Heroicon::QuestionMarkCircle, tooltip: Help::tip('order.reassign_reason'))
                    ->helperText(__('Almashtirishda majburiy.'))
                    ->maxLength(200),
            ])
            ->visible(fn (?Order $record): bool => $record !== null && self::allowed() && app(OrderAssignmentService::class)->canAssign($record))
            ->action(function (Order $record, array $data): void {
                abort_unless(self::allowed(), 403);

                self::run(fn () => app(OrderAssignmentService::class)->assign(
                    $record,
                    Courier::query()->findOrFail((int) $data['courier_id']),
                    auth()->user(),
                    $data['reason'] ?? null,
                ), 'Kuryer biriktirildi');
            });
    }

    public static function unassign(): Action
    {
        return Action::make('unassignCourier')
            ->tooltip(Help::tip('order.unassign'))
            ->label(__('Kuryerni olib tashlash'))
            ->icon('heroicon-o-x-mark')
            ->color('gray')
            ->modalDescription(__('Buyurtma «Ready» holatiga qaytadi va kuryerga xabar boradi.'))
            ->schema([
                TextInput::make('reason')->label(__('Sabab'))->hintIcon(Heroicon::QuestionMarkCircle, tooltip: Help::tip('order.unassign_reason'))->required()->maxLength(200),
            ])
            ->visible(fn (?Order $record): bool => $record !== null && self::allowed() && app(OrderAssignmentService::class)->canUnassign($record))
            ->action(function (Order $record, array $data): void {
                abort_unless(self::allowed(), 403);

                self::run(
                    fn () => app(OrderAssignmentService::class)->unassign($record, auth()->user(), $data['reason'] ?? null),
                    'Kuryer olib tashlandi',
                );
            });
    }

    /**
     * Berilgan punktga xizmat qila oladigan, smenadagi kuryerlar (punkt berilmasa hammasi).
     *
     * @return array<int, string>
     */
    public static function courierOptions(?int $apartmentId = null): array
    {
        $max = max(1, (int) config('courier.max_active_orders', 3));

        return Courier::query()
            ->active()
            ->where('on_shift', true)
            ->where('on_pause', false)
            ->when($apartmentId !== null, fn ($query) => $query->where(
                fn ($q) => $q->where('apartment_id', $apartmentId)->orWhereNull('apartment_id'),
            ))
            ->with('user:id,name')
            ->withCount(['orders as active_count' => fn ($query) => $query->whereIn('status', CourierState::activeOrderValues())])
            ->orderBy('active_count')
            ->get()
            ->mapWithKeys(fn (Courier $courier): array => [
                $courier->id => ($courier->user?->name ?? '#'.$courier->id).' · '.$courier->phone.' ('.$courier->active_count.'/'.$max.')',
            ])
            ->all();
    }

    private static function allowed(): bool
    {
        return (bool) auth()->user()?->can('assignCourier', Order::class);
    }

    private static function run(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title(__((string) collect($e->errors())->flatten()->first()))->danger()->send();

            return;
        }

        Notification::make()->title(__($success))->success()->send();
    }
}
