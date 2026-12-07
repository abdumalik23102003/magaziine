<?php

namespace Tests\Feature;

use App\Filament\Resources\Apartments\Pages\EditApartment;
use App\Filament\Resources\Apartments\RelationManagers\ProductsRelationManager;
use App\Models\Apartment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Apartments\ApartmentProductImporter;
use App\Support\Help;
use App\Support\SimpleXlsx;
use App\Support\SpreadsheetReader;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ApartmentBulkAssignTest extends TestCase
{
    use RefreshDatabase;

    private function tempFile(string $content, string $ext): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.'.$ext;
        file_put_contents($path, $content);

        return $path;
    }

    public function test_every_help_key_used_in_code_exists(): void
    {
        preg_match_all("/Help::tip\('([a-z_]+\.[a-z_]+)'\)/", $this->allSource(), $m);
        preg_match_all("/\), '([a-z_]+\.[a-z_]+)'\)/", $this->allSource(), $m2);

        $groups = array_keys(trans('help', [], 'uz'));
        $keys = array_values(array_filter(array_unique([...$m[1], ...$m2[1]]), fn (string $key): bool => in_array(explode('.', $key)[0], $groups, true)));
        $this->assertNotEmpty($keys);

        foreach ($keys as $key) {
            $this->assertNotSame('help.'.$key, Help::tip($key), "Yordam matni yo'q: {$key}");
        }
    }

    private function allSource(): string
    {
        $source = '';
        foreach (['app/Filament', 'app/Support'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $source .= file_get_contents($file->getPathname());
                }
            }
        }

        return $source;
    }

    public function test_csv_and_xlsx_are_read_with_the_same_shape(): void
    {
        $csv = $this->tempFile("sku;stock;price\nA-1;5;1000\n", 'csv');
        $xlsx = $this->tempFile(SimpleXlsx::make('s', ['sku', 'stock', 'price'], [['A-1', '5', '1000']]), 'xlsx');

        $expected = [['sku' => 'A-1', 'stock' => '5', 'price' => '1000']];

        $this->assertSame($expected, SpreadsheetReader::read($csv, 'csv'));
        $this->assertSame($expected, SpreadsheetReader::read($xlsx, 'xlsx'));
        $this->expectException(\InvalidArgumentException::class);
        SpreadsheetReader::read($csv, 'pdf');
    }

    public function test_import_adds_updates_and_reports_bad_rows(): void
    {
        $apartment = Apartment::factory()->create();
        $known = ProductVariant::factory()->create(['sku' => 'KNOWN-1']);
        $named = Product::factory()->create(['name' => 'Olma']);

        $result = app(ApartmentProductImporter::class)->import($apartment, [
            ['sku' => 'KNOWN-1', 'name' => '', 'stock' => '7', 'price' => '12 000'],
            ['sku' => '', 'name' => 'olma', 'stock' => '', 'price' => ''],
            ['sku' => 'NOPE', 'name' => '', 'stock' => '1', 'price' => ''],
            ['sku' => 'KNOWN-1', 'name' => '', 'stock' => '-3', 'price' => ''],
        ]);

        $this->assertSame(2, $result['added']);
        $this->assertCount(2, $result['errors']);
        $this->assertStringContainsString(__('Qator :line', ['line' => 4]), $result['errors'][0]);
        $pivot = $apartment->products()->whereKey($known->product_id)->first()->pivot;
        $this->assertSame(7, (int) $pivot->stock);
        $this->assertSame(12000, (int) $pivot->price);
        $this->assertNull($apartment->products()->whereKey($named->id)->first()->pivot->stock);

        $again = app(ApartmentProductImporter::class)->import($apartment, [['sku' => 'KNOWN-1', 'stock' => '9', 'price' => '']]);
        $this->assertSame(1, $again['updated']);
        $this->assertSame(9, (int) $apartment->products()->whereKey($known->product_id)->first()->pivot->stock);
    }

    public function test_several_products_can_be_attached_and_bulk_edited(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $apartment = Apartment::factory()->create();
        $products = Product::factory()->count(3)->create();

        $component = Livewire::test(ProductsRelationManager::class, ['ownerRecord' => $apartment, 'pageClass' => EditApartment::class]);
        $component->callAction(TestAction::make('attach')->table(), ['recordId' => $products->pluck('id')->all(), 'stock' => 4]);

        $this->assertSame(3, $apartment->products()->count());
        $this->assertSame(4, (int) $apartment->products()->first()->pivot->stock);

        $component->callAction(TestAction::make('attachAll')->table());
        $component->callTableBulkAction('bulkEdit', $products->pluck('id')->all(), ['stock' => 11, 'price' => null]);

        $this->assertSame(11, (int) $apartment->products()->first()->pivot->stock);
    }
}
