<?php

namespace Tests\Feature;

use Tests\TestCase;

class JsNoDollarTest extends TestCase
{
    public function test_js_files_have_no_hardcoded_dollar_money(): void
    {
        $bad = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(public_path('js')));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.js')) {
                continue;
            }

            // Filament'ning vendor/generated JS fayllari loyiha kodi emas.
            if (str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'filament'.DIRECTORY_SEPARATOR)) {
                continue;
            }

            $text = (string) file_get_contents($file->getPathname());

            if (str_contains($text, "'$' +") || str_contains($text, "'$'+") || str_contains($text, '$${')) {
                $bad[] = $file->getPathname();
            }
        }

        $this->assertSame([], $bad, 'JS da qattiq $ qolgan');
    }

    public function test_money_js_and_layouts_are_wired(): void
    {
        $this->assertFileExists(public_path('js/money.js'));
        $this->assertStringContainsString('js/money.js', (string) file_get_contents(resource_path('views/layouts/app.blade.php')));
        $this->assertStringContainsString('js/money.js', (string) file_get_contents(resource_path('views/tma/layout.blade.php')));
        $this->assertStringContainsString('FM_CURRENCY', (string) file_get_contents(resource_path('views/tma/layout.blade.php')));
    }
}
