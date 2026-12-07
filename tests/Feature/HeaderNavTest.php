<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderNavTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_has_a_single_nav_row_in_the_expected_order(): void
    {
        Category::factory()->create(['name' => 'Bakery', 'slug' => 'bakery']);

        $response = $this->get('/')
            ->assertOk()
            ->assertSeeInOrder([__('site.nav.all_departments'), __('site.nav.pages'), __('site.nav.catalog'), 'data-fit-pills', 'Bakery', __('site.nav.deals'), 'cursor-toggle'], false);

        $this->assertSame(1, substr_count($response->getContent(), 'data-fit-pills'));
    }
}
