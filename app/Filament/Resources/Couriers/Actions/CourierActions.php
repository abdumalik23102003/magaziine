<?php

namespace App\Filament\Resources\Couriers\Actions;

use App\Enums\CourierVehicle;
use App\Models\Courier;
use App\Services\Couriers\CourierInviteService;
use App\Services\Couriers\CourierService;
use App\Support\Help;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/** Kuryer tugmalari. Ko'rinish ham, bajarish ham CourierPolicy orqali. */
class CourierActions
{
    public static function addByPhone(): Action
    {
        return Action::make('addByPhone')
            ->tooltip(Help::tip('courier.add_by_phone'))
            ->label(__("Telefon bo'yicha qo'shish"))
            ->icon('heroicon-o-phone')
            ->color('primary')
            ->modalHeading(__('Mavjud mijozni kuryer qilish'))
            ->schema([
                TextInput::make('phone')
                    ->label(__('Mijoz telefoni'))
                    ->hintIcon(Heroicon::QuestionMarkCircle, tooltip: Help::tip('courier.add_by_phone'))
                    ->helperText(__("Mijoz saytda yoki botda ro'yxatdan o'tgan va telefonini profiliga yozgan bo'lishi kerak."))
                    ->required()
                    ->minLength(7)
                    ->maxLength(32)
                    ->regex('/^[0-9+()\-\s]+$/'),
                Select::make('vehicle')
                    ->label(__('Transport'))
                    ->hintIcon(Heroicon::QuestionMarkCircle, tooltip: Help::tip('courier.vehicle'))
                    ->options(CourierVehicle::class)
                    ->default(CourierVehicle::None->value)
                    ->required(),
                TextInput::make('delivery_rate')
                    ->label(__('Har yetkazish uchun haq (so\'m)'))
                    ->hintIcon(Heroicon::QuestionMarkCircle, tooltip: Help::tip('courier.rate'))
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
            ])
            ->visible(fn (): bool => (bool) auth()->user()?->can('create', Courier::class))
            ->action(function (array $data): void {
                abort_unless(auth()->user()?->can('create', Courier::class), 403);

                self::run(function () use ($data): void {
                    $service = app(CourierService::class);
                    $user = $service->findCustomerByPhone((string) $data['phone']);

                    $service->add(
                        $user,
                        (string) $data['phone'],
                        auth()->user(),
                        $data['vehicle'] instanceof CourierVehicle
                            ? $data['vehicle']
                            : CourierVehicle::from((string) $data['vehicle']),
                        $data['delivery_rate'],
                    );
                }, "Kuryer qo'shildi");
            });
    }

    public static function invite(): Action
    {
        return Action::make('invite')
            ->tooltip(Help::tip('courier.invite'))
            ->label(__('Taklif havolasi'))
            ->icon('heroicon-o-link')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('Kuryer taklif havolasi'))
            ->modalDescription(__("Bir martalik havola yaratiladi va 24 soat amal qiladi. Uni kuryer bo'ladigan odamga yuboring: u botda telefonini yuboradi va kuryer bo'ladi."))
            ->visible(fn (): bool => (bool) auth()->user()?->can('create', Courier::class))
            ->action(function (): void {
                abort_unless(auth()->user()?->can('create', Courier::class), 403);

                $issued = app(CourierInviteService::class)->issue(auth()->user());
                $link = $issued['url'] ?? ('/start '.CourierInviteService::PREFIX.$issued['token']);

                Notification::make()
                    ->title(__('Taklif havolasi tayyor (24 soat, bir marta)'))
                    ->body($link)
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    public static function block(): Action
    {
        return Action::make('block')
            ->tooltip(Help::tip('courier.block'))
            ->label(__('Bloklash'))
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(__("Kuryerning ochiq smenasi yopiladi va u yangi buyurtma ola olmaydi. Mavjud buyurtmalarini qayta biriktirish kerak bo'ladi."))
            ->visible(fn (Courier $record): bool => $record->isActive() && (bool) auth()->user()?->can('update', $record))
            ->action(fn (Courier $record) => self::run(
                fn () => app(CourierService::class)->block(self::authorized($record, 'update'), auth()->user()),
                'Kuryer bloklandi',
            ));
    }

    public static function unblock(): Action
    {
        return Action::make('unblock')
            ->tooltip(Help::tip('courier.unblock'))
            ->label(__('Blokdan chiqarish'))
            ->icon('heroicon-o-lock-open')
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (Courier $record): bool => ! $record->isActive() && (bool) auth()->user()?->can('update', $record))
            ->action(fn (Courier $record) => self::run(
                fn () => app(CourierService::class)->unblock(self::authorized($record, 'update'), auth()->user()),
                'Kuryer blokdan chiqarildi',
            ));
    }

    public static function remove(): Action
    {
        return Action::make('remove')
            ->tooltip(Help::tip('courier.remove'))
            ->label(__('Olib tashlash'))
            ->icon('heroicon-o-trash')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(__("Kuryerlik olib tashlanadi. Mijoz hisobi va kassa tarixi saqlanadi, kerak bo'lsa qayta qo'shish mumkin."))
            ->visible(fn (Courier $record): bool => (bool) auth()->user()?->can('delete', $record))
            ->action(fn (Courier $record) => self::run(
                fn () => app(CourierService::class)->remove(self::authorized($record, 'delete'), auth()->user()),
                'Kuryer olib tashlandi',
            ));
    }

    private static function authorized(Courier $record, string $ability): Courier
    {
        abort_unless(auth()->user()?->can($ability, $record), 403);

        return $record;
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
