<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Support\Help;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Sozlamalar: butun sayt, admin panel, Mini App, bot va API uchun umumiy interfeys tili. Faqat admin. */
class SiteSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Sozlamalar';

    protected static ?string $title = 'Sozlamalar';

    protected static ?string $slug = 'settings';

    protected static ?int $navigationSort = 99;

    protected string $view = 'filament.pages.site-settings';

    /** @var array{locale?: string} */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    public function mount(): void
    {
        $this->form->fill(['locale' => Settings::locale()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Help::field(
                    Select::make('locale')
                        ->label('Interfeys tili')
                        ->options(['uz' => "O'zbekcha", 'ru' => 'Русский', 'en' => 'English'])
                        ->required()
                        ->native(false),
                    'settings.locale',
                ),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label('Saqlash')->action('save'),
        ];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $locale = Settings::supported((string) ($this->form->getState()['locale'] ?? ''));
        abort_if($locale === null, 422);

        Settings::set(Settings::LOCALE, $locale);

        Notification::make()->title('Saqlandi')->success()->send();
    }
}
