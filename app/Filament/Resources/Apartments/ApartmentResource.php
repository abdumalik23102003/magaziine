<?php

namespace App\Filament\Resources\Apartments;

use App\Filament\Concerns\TranslatesResourceLabels;
use App\Filament\Resources\Apartments\Pages\CreateApartment;
use App\Filament\Resources\Apartments\Pages\EditApartment;
use App\Filament\Resources\Apartments\Pages\ListApartments;
use App\Filament\Resources\Apartments\RelationManagers\CouriersRelationManager;
use App\Filament\Resources\Apartments\RelationManagers\ProductsRelationManager;
use App\Filament\Resources\Apartments\RelationManagers\StaffRelationManager;
use App\Models\Apartment;
use App\Support\Help;
use App\Support\MapLink;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** Apartmentlar (nuqta/filial): faqat admin (ApartmentPolicy). */
class ApartmentResource extends Resource
{
    use TranslatesResourceLabels;

    protected static ?string $model = Apartment::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Apartmentlar';

    protected static ?string $modelLabel = 'apartment';

    protected static ?string $pluralModelLabel = 'Apartmentlar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 9;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Help::field(TextInput::make('name')->label(__('Nomi'))->required()->maxLength(255)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, callable $set, ?Apartment $record) => $record ? null : $set('slug', Str::slug((string) $state))), 'apartment.name'),
            Help::field(TextInput::make('slug')->label(__('ID (slug)'))->required()->maxLength(255)->alphaDash()->unique(ignoreRecord: true), 'apartment.slug'),
            Help::field(TextInput::make('address')->label(__('Manzil'))->maxLength(255), 'apartment.address'),
            Help::field(TextInput::make('phone')->label(__('Telefon'))->tel()->maxLength(32), 'apartment.phone'),
            View::make('filament.forms.apartment-map')->columnSpanFull(),
            Help::field(TextInput::make('lat')->label(__('Kenglik (lat)'))->numeric()->minValue(-90)->maxValue(90)->live(onBlur: true)
                ->requiredWith('lng')->validationMessages(['required_with' => __('Joylashuv uchun kenglik va uzunlik birga kerak.')])
                ->helperText(__('Ixtiyoriy: xaritadan belgilang yoki koordinatani yozing. Bo\'sh qoldirsa ham bo\'ladi.')), 'apartment.lat'),
            Help::field(TextInput::make('lng')->label(__('Uzunlik (lng)'))->numeric()->minValue(-180)->maxValue(180)->live(onBlur: true)
                ->requiredWith('lat')->validationMessages(['required_with' => __('Joylashuv uchun kenglik va uzunlik birga kerak.')])
                ->rules([fn (Get $get, ?Apartment $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) { /* apartment_location: bir joyda ikki punkt bo'lmaydi */
                    if ($value === null || $value === '' || $get('lat') === null || $get('lat') === '') {
                        return;
                    }

                    $exists = Apartment::query()->where('lat', $get('lat'))->where('lng', $value)->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists();
                    if ($exists) {
                        $fail(__('Bu lokatsiyada boshqa punkt bor.'));
                    }
                }]), 'apartment.lng'),
            Help::field(TextInput::make('radius_km')->label(__('Radius (km)'))->numeric()->minValue(0.1)->maxValue(500)->default(10)->required(), 'apartment.radius'),
            Help::field(TextInput::make('timezone')->label(__('Vaqt zonasi'))->default('Asia/Tashkent')->required()->maxLength(64), 'apartment.timezone'),
            Help::field(Toggle::make('is_active')->label(__('Faol'))->default(true), 'apartment.active'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Nomi'))->searchable()->sortable(),
                TextColumn::make('slug')->label(__('ID'))->searchable(),
                TextColumn::make('address')->label(__('Manzil'))->limit(40)->placeholder('-')
                    ->url(fn (Apartment $record): ?string => MapLink::point($record->lat, $record->lng) ?? MapLink::search($record->address), shouldOpenInNewTab: true),
                TextColumn::make('radius_km')->label(__('Radius'))->suffix(__(' km')),
                TextColumn::make('staff_count')->counts('staff')->label(__('Xodim')),
                TextColumn::make('couriers_count')->counts('couriers')->label(__('Kuryer')),
                TextColumn::make('products_count')->counts('products')->label(__('Mahsulot')),
                IconColumn::make('is_active')->label(__('Faol'))->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (Apartment $record): bool => $record->slug === Apartment::MAIN_SLUG),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            StaffRelationManager::class,
            CouriersRelationManager::class,
            ProductsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApartments::route('/'),
            'create' => CreateApartment::route('/create'),
            'edit' => EditApartment::route('/{record}/edit'),
        ];
    }
}
