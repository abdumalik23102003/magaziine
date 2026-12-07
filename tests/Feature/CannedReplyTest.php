<?php

namespace Tests\Feature;

use App\Models\CannedReply;
use Database\Seeders\CannedReplySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CannedReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_twelve_replies_per_language_and_is_idempotent(): void
    {
        $this->seed(CannedReplySeeder::class);
        $this->seed(CannedReplySeeder::class);

        foreach (CannedReply::LOCALES as $locale) {
            $this->assertSame(12, CannedReply::query()->where('locale', $locale)->count());
        }
    }

    public function test_customer_language_replies_come_first(): void
    {
        CannedReply::factory()->locale('uz')->create(['title' => 'A uz']);
        CannedReply::factory()->locale('ru')->create(['title' => 'B ru']);
        CannedReply::factory()->locale('en')->create(['title' => 'C en']);

        $this->assertSame('B ru', CannedReply::query()->orderedForLocale('ru')->first()->title);
        $this->assertSame('C en', CannedReply::query()->orderedForLocale('en')->first()->title);
        $this->assertSame('A uz', CannedReply::query()->orderedForLocale(null)->first()->title);
    }
}
