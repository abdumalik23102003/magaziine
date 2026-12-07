<?php

namespace App\Filament\Pages\Concerns;

use App\Enums\CourierTransactionType as Type;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Services\Couriers\CourierLedger;
use App\Services\Couriers\ShiftSettlement;
use App\Support\Staff;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Pul amallari (modal oynalar): kassaga topshirish va smena qabuli (admin, moderator);
 * bonus, jarima, to'lov va tuzatish (faqat admin; sabab majburiy). Kassa terminali va Kuryer hisobi sahifalari uchun umumiy.
 */
trait ManagesCourierMoney
{
    public function handoverAction(): Action
    {
        return Action::make('handover')
            ->label('Kassaga topshirdi')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('success')
            ->modalHeading(fn (array $arguments): string => 'Naqd topshirildi: '.$this->courierName($arguments))
            ->modalDescription('Kuryer kassaga topshirgan summani kiriting. Qarz shu summaga kamayadi.')
            ->fillForm(function (array $arguments): array {
                $debt = app(CourierLedger::class)->cashDebt($this->courierFrom($arguments));

                return ['amount' => (float) $debt > 0 ? $debt : null];
            })
            ->schema([
                TextInput::make('amount')->label('Topshirilgan summa')->numeric()->minValue(0.01)->required(),
                TextInput::make('note')->label('Izoh')->maxLength(200),
            ])
            ->action(function (array $arguments, array $data): void {
                abort_unless($this->canHandle(), 403);

                $this->runMoney(
                    fn () => app(CourierLedger::class)->record($this->courierFrom($arguments), Type::Handover, (string) $data['amount'], $data['note'] ?? null, auth()->user()),
                    'Kassaga topshirish yozildi',
                );
            });
    }

    public function settleAction(): Action
    {
        return Action::make('settle')
            ->label('Smenani qabul qilish')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('primary')
            ->modalHeading('Smenani qabul qilish')
            ->modalDescription("Kuryer topshirgan naqdni kiriting. Yig'ilgandan kam bo'lsa farq sababini yozing: farq kuryer qarzida qoladi.")
            ->fillForm(fn (array $arguments): array => [
                'amount' => (string) CourierShift::query()->whereKey((int) ($arguments['shift'] ?? 0))->value('cash_collected'),
            ])
            ->schema([
                TextInput::make('amount')->label('Topshirilgan summa')->numeric()->minValue(0)->required(),
                TextInput::make('note')->label('Farq sababi / izoh')->maxLength(200),
            ])
            ->action(function (array $arguments, array $data): void {
                abort_unless($this->canHandle(), 403);

                $shift = CourierShift::query()->findOrFail((int) ($arguments['shift'] ?? 0));
                $this->runMoney(
                    fn () => app(ShiftSettlement::class)->settle($shift, (string) $data['amount'], auth()->user(), $data['note'] ?? null),
                    'Smena qabul qilindi',
                );
            });
    }

    public function bonusAction(): Action
    {
        return $this->adminAction('bonus', 'Bonus', 'heroicon-o-gift', 'success', Type::Bonus);
    }

    public function penaltyAction(): Action
    {
        return $this->adminAction('penalty', 'Jarima', 'heroicon-o-exclamation-triangle', 'danger', Type::Penalty);
    }

    public function payoutAction(): Action
    {
        return $this->adminAction('payout', "Ish haqi to'lovi", 'heroicon-o-banknotes', 'warning', Type::Payout);
    }

    public function adjustmentAction(): Action
    {
        return $this->adminAction('adjustment', 'Qarzni tuzatish', 'heroicon-o-adjustments-horizontal', 'gray', Type::Adjustment);
    }

    private function adminAction(string $name, string $label, string $icon, string $color, Type $type): Action
    {
        $signed = $type === Type::Adjustment;

        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->modalHeading(fn (array $arguments): string => $label.': '.$this->courierName($arguments))
            ->modalDescription($signed ? 'Musbat summa qarzni oshiradi, manfiy kamaytiradi.' : null)
            ->fillForm(function (array $arguments) use ($type): array {
                if ($type !== Type::Payout) {
                    return [];
                }

                $balance = app(CourierLedger::class)->earningsBalance($this->courierFrom($arguments));

                return ['amount' => (float) $balance > 0 ? $balance : null];
            })
            ->schema([
                $signed
                    ? TextInput::make('amount')->label('Summa (+/-)')->numeric()->required()
                    : TextInput::make('amount')->label('Summa')->numeric()->minValue(0.01)->required(),
                TextInput::make('note')->label('Sabab')->required()->maxLength(200),
            ])
            ->action(function (array $arguments, array $data) use ($type, $label): void {
                abort_unless(Staff::isAdmin(auth()->user()) && auth()->user()->is_active, 403);

                $this->runMoney(
                    fn () => app(CourierLedger::class)->record($this->courierFrom($arguments), $type, (string) $data['amount'], $data['note'] ?? null, auth()->user()),
                    $label.' yozildi',
                );
            });
    }

    protected function canHandle(): bool
    {
        $user = auth()->user();

        return Staff::isModerator($user) && (bool) $user?->is_active;
    }

    /** @param  array<string, mixed>  $arguments */
    protected function courierFrom(array $arguments): Courier
    {
        return Courier::withTrashed()->findOrFail((int) ($arguments['courier'] ?? 0));
    }

    /** @param  array<string, mixed>  $arguments */
    protected function courierName(array $arguments): string
    {
        $courier = Courier::withTrashed()->with('user:id,name')->find((int) ($arguments['courier'] ?? 0));

        return $courier?->user?->name ?? ('#'.($arguments['courier'] ?? '?'));
    }

    protected function runMoney(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

            return;
        }

        if (method_exists($this, 'afterMoney')) {
            $this->afterMoney();
        }

        Notification::make()->title($success)->success()->send();
    }
}
