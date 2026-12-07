<?php

namespace App\Filament\Resources\Apartments\RelationManagers;

use App\Filament\Concerns\TranslatesRelationLabels;
use App\Models\Apartment;
use App\Models\Product;
use App\Services\Apartments\ApartmentProductImporter;
use App\Support\Help;
use App\Support\Money;
use App\Support\SimpleXlsx;
use App\Support\SpreadsheetReader;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Nuqtadagi mahsulotlar: qoldiq (bo'sh = umumiy) va ixtiyoriy narx (bo'sh = umumiy narx). Ko'p biriktirish, ommaviy tahrir, Excel import. */
class ProductsRelationManager extends RelationManager
{
    use TranslatesRelationLabels;

    protected static string $relationship = 'products';

    protected static ?string $title = 'Mahsulotlar';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label(__('Nomi'))->searchable(),
                TextColumn::make('pivot.stock')->label(__('Qoldiq'))->placeholder(__('umumiy')),
                TextColumn::make('pivot.price')->label(__('Narx'))
                    ->formatStateUsing(fn ($state): string => $state === null ? __('umumiy') : Money::display($state)),
            ])
            ->headerActions([
                Help::action(AttachAction::make()
                    ->label(__('Mahsulot biriktirish'))
                    ->multiple()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name'])
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        self::stockInput(),
                        self::priceInput(),
                    ]), 'products.attach'),
                Help::action(Action::make('attachAll')
                    ->label(__('Hammasini qo\'shish'))
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->action(function (): void {
                        $apartment = $this->apartment();
                        $ids = Product::query()->active()->whereNotIn('id', $apartment->products()->pluck('products.id'))->pluck('id');
                        $apartment->products()->attach($ids->all());
                        Notification::make()->title(__(":count ta mahsulot qo'shildi", ['count' => $ids->count()]))->success()->send();
                    }), 'products.attach_all'),
                Help::action(Action::make('import')
                    ->label(__('Excel/CSV yuklash'))
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->color('gray')
                    ->modalHeading(__('Mahsulotlarni fayldan yuklash'))
                    ->modalSubmitActionLabel(__('Yuklash'))
                    ->schema([
                        FileUpload::make('file')
                            ->label(__('Fayl (.xlsx yoki .csv)'))
                            ->disk('local')->directory('imports')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                            ])
                            ->maxSize(2048)
                            ->hintIcon(Heroicon::QuestionMarkCircle, tooltip: Help::tip('products.file'))
                            ->required(),
                    ])
                    ->action(fn (array $data) => $this->runImport((string) $data['file'])), 'products.import'),
                Help::action(Action::make('template')
                    ->label(__('Namuna fayl'))
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->action(fn () => response()->streamDownload(
                        fn () => print SimpleXlsx::make('products', ['sku', 'name', 'stock', 'price'], [['SKU-00001', '', '50', '15000'], ['', 'Mahsulot nomi', '', '']]),
                        'apartment-products-template.xlsx',
                    )), 'products.template'),
            ])
            ->recordActions([
                Action::make('editPivot')
                    ->label(__('Qoldiq va narx'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->fillForm(fn (Product $record): array => ['stock' => $record->pivot->stock, 'price' => $record->pivot->price])
                    ->schema([self::stockInput(), self::priceInput()])
                    ->action(function (Product $record, array $data): void {
                        $this->apartment()->products()->updateExistingPivot($record->id, self::pivot($data));
                    }),
                Help::action(DetachAction::make(), 'products.detach'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    Help::action(BulkAction::make('bulkEdit')
                        ->label(__('Qoldiq/narxni o\'zgartirish'))
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->schema([self::stockInput(), self::priceInput()])
                        ->action(function (Collection $records, array $data): void {
                            $values = array_filter(self::pivot($data), fn ($v) => $v !== null);

                            if ($values === []) {
                                Notification::make()->title(__('Qoldiq yoki narx kiriting'))->warning()->send();

                                return;
                            }

                            foreach ($records as $record) {
                                $this->apartment()->products()->updateExistingPivot($record->id, $values);
                            }

                            Notification::make()->title(__(':count ta mahsulot yangilandi', ['count' => $records->count()]))->success()->send();
                        })->deselectRecordsAfterCompletion(), 'products.bulk_edit'),
                    DetachBulkAction::make(),
                ]),
            ]);
    }

    private function apartment(): Apartment
    {
        /** @var Apartment $apartment */
        $apartment = $this->getOwnerRecord();

        return $apartment;
    }

    private function runImport(string $file): void
    {
        $path = Storage::disk('local')->path($file);

        try {
            $rows = SpreadsheetReader::read($path, pathinfo($file, PATHINFO_EXTENSION));
            $result = app(ApartmentProductImporter::class)->import($this->apartment(), $rows);
        } catch (InvalidArgumentException $e) {
            Notification::make()->title(__($e->getMessage()))->danger()->send();

            return;
        } finally {
            Storage::disk('local')->delete($file);
        }

        $errors = count($result['errors']);

        Notification::make()
            ->title(__("Qo'shildi: :added, yangilandi: :updated, xato: :errors", ['added' => $result['added'], 'updated' => $result['updated'], 'errors' => $errors]))
            ->body($errors ? implode("\n", array_slice($result['errors'], 0, 10)).($errors > 10 ? "\n..." : '') : null)
            ->color($errors ? 'warning' : 'success')
            ->persistent($errors > 0)
            ->send();
    }

    private static function stockInput(): TextInput
    {
        return Help::field(TextInput::make('stock')->label(__('Qoldiq'))->numeric()->integer()->minValue(0), 'products.stock');
    }

    private static function priceInput(): TextInput
    {
        return Help::field(TextInput::make('price')->label(__('Narx'))->numeric()->minValue(0)->suffix(Money::suffix()), 'products.price');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{stock: ?int, price: ?int}
     */
    private static function pivot(array $data): array
    {
        return [
            'stock' => filled($data['stock'] ?? null) ? (int) $data['stock'] : null,
            'price' => filled($data['price'] ?? null) ? Money::roundSom($data['price']) : null,
        ];
    }
}
