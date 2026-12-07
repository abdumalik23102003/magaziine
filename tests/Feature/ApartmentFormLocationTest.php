<?php

namespace Tests\Feature;

use App\Filament\Resources\Apartments\Pages\CreateApartment;
use App\Models\Apartment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ApartmentFormLocationTest extends TestCase
{
    use RefreshDatabase;

    private function create(array $data)
    {
        $this->actingAs(User::factory()->admin()->create());

        return Livewire::test(CreateApartment::class)->fillForm(['name' => 'Chilonzor', 'slug' => 'chilonzor', 'radius_km' => 10, 'timezone' => 'Asia/Tashkent', ...$data])->call('create');
    }

    public function test_an_apartment_can_be_created_without_a_location(): void
    {
        $this->create(['lat' => null, 'lng' => null])->assertHasNoFormErrors();

        $this->assertNull(Apartment::query()->where('slug', 'chilonzor')->first()->lat);
    }

    public function test_an_apartment_can_be_created_with_a_picked_location(): void
    {
        $this->create(['lat' => 41.2711, 'lng' => 69.2034])->assertHasNoFormErrors();

        $this->assertEqualsWithDelta(41.2711, (float) Apartment::query()->where('slug', 'chilonzor')->first()->lat, 0.0001);
    }

    public function test_a_half_filled_location_is_rejected(): void
    {
        $this->create(['lat' => 41.2711, 'lng' => null])->assertHasFormErrors(['lng']);
    }

    public function test_two_apartments_cannot_share_one_location(): void
    {
        Apartment::factory()->create(['lat' => 41.2711, 'lng' => 69.2034]);

        $this->create(['lat' => 41.2711, 'lng' => 69.2034])->assertHasFormErrors(['lng']);
    }
}
