<?php

namespace App\Filament\Pages\Concerns;

use App\Filament\Resources\Orders\Actions\CourierAssignActions;
use App\Models\Courier;
use App\Models\Order;
use App\Services\Couriers\OrderAssignmentService;
use App\Support\Help;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

/** Karta tugmalari: kuryer biriktirish (smenadagi kuryerlar orasidan). */
trait HandlesCashierActions
{
    public function assignAction(): Action
    {
        return Action::make('assign')
            ->tooltip(Help::tip('order.assign'))
            ->label(__('Kuryer biriktirish'))
            ->icon('heroicon-o-truck')
            ->color('primary')
            ->modalHeading(fn (array $arguments): string => __('Kuryer: :number', ['number' => $this->orderNumber($arguments)]))
            ->schema([
                Select::make('courier_id')
                    ->label(__('Smenadagi kuryer'))
                    ->options(fn (array $arguments): array => CourierAssignActions::courierOptions(
                        Order::query()->whereKey((int) ($arguments['order'] ?? 0))->value('apartment_id'),
                    ))
                    ->required(),
                TextInput::make('reason')->label(__('Sabab (almashtirishda majburiy)'))->hintIcon(Heroicon::QuestionMarkCircle, tooltip: Help::tip('order.reassign_reason'))->maxLength(200),
            ])
            ->action(function (array $arguments, array $data): void {
                abort_unless(auth()->user()?->can('assignCourier', Order::class), 403);

                $order = Order::query()->findOrFail((int) ($arguments['order'] ?? 0));
                $courier = Courier::query()->findOrFail((int) $data['courier_id']);

                $this->runMoney(
                    fn () => app(OrderAssignmentService::class)->assign($order, $courier, auth()->user(), $data['reason'] ?? null),
                    'Kuryer biriktirildi',
                );
            });
    }

    /** @param  array<string, mixed>  $arguments */
    protected function orderNumber(array $arguments): string
    {
        $order = Order::query()->find((int) ($arguments['order'] ?? 0));

        return $order?->number ?? '';
    }
}
