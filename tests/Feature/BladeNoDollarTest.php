<?php

namespace Tests\Feature;

use Tests\TestCase;

class BladeNoDollarTest extends TestCase
{
    public function test_views_have_no_hardcoded_dollar_prices(): void
    {
        $bad = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $text = (string) file_get_contents($file->getPathname());

            if (str_contains($text, '${{') || str_contains($text, "'\$'.")) {
                $bad[] = $file->getPathname();
            }
        }

        $this->assertSame([], $bad, 'Blade da qattiq $ narx qolgan');
    }
}
