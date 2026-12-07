<?php

namespace Tests\Feature;

use App\Models\ProductVariant;
use Tests\TestCase;

class SomFilamentSeedTest extends TestCase
{
    public function test_discount_price_is_rounded_to_whole_som(): void
    {
        $exact = (new ProductVariant)->forceFill(['price' => '15000.00', 'discount_percentage' => 15]);
        $fraction = (new ProductVariant)->forceFill(['price' => '9999.00', 'discount_percentage' => 10]);

        $this->assertSame('12750.00', $exact->final_price);
        $this->assertSame('8999.00', $fraction->final_price);
    }

    public function test_filament_has_no_usd_money_columns_or_dollar_prefix(): void
    {
        $bad = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament')));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            $text = (string) file_get_contents($file->getPathname());

            if (str_contains($text, "money('USD')") || str_contains($text, "prefix('$')") || str_contains($text, "'$'.number_format")) {
                $bad[] = $file->getPathname();
            }
        }

        $this->assertSame([], $bad);
    }

    public function test_demo_catalog_uses_whole_som_prices(): void
    {
        $products = (require database_path('seeders/Demo/data/catalog.php'))['products'];

        foreach ($products as [$slug, , , , , $variants]) {
            foreach ($variants as [, $price]) {
                $this->assertIsInt($price, "{$slug}: narx butun so'mda bo'lsin");
            }
        }
    }
}
