<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Models\User;
use App\Services\Accounts\StaffTelegramService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/** Xodim o'z Telegramini ulaydi: botda xodim menyusi shu Telegram uchun ochiladi. */
class StaffTelegram extends Page
{
    use TranslatesPageLabels;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Telegramni ulash';

    protected static ?string $title = 'Telegramni ulash (xodim)';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.staff-telegram';

    /** Hozirgina yaratilgan havola yoki buyruq (faqat shu xodimga ko'rinadi). */
    public ?string $link = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_active && $user->isStaff();
    }

    #[Computed]
    public function staff(): ?User
    {
        return auth()->user()?->fresh();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect')
                ->label(__('Kod yaratish'))
                ->icon('heroicon-o-link')
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $issued = app(StaffTelegramService::class)->issue(auth()->user());
                    } catch (ValidationException $e) {
                        Notification::make()->title(__((string) collect($e->errors())->flatten()->first()))->danger()->send();

                        return;
                    }

                    $this->link = $issued['url'] ?? ('/staff '.$issued['token']);
                }),
            Action::make('disconnect')
                ->label(__('Telegramni uzish'))
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->staff?->staff_telegram_id !== null)
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    app(StaffTelegramService::class)->unlink(auth()->user());
                    $this->link = null;
                    unset($this->staff);

                    Notification::make()->title(__('Telegram uzildi'))->success()->send();
                }),
        ];
    }
}
