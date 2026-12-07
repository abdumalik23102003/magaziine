<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\Catalog\BrandService;
use Tests\TestCase;

class MediaUrlTest extends TestCase
{
    public function test_uploaded_files_use_host_independent_urls(): void
    {
        $user = (new User)->forceFill(['avatar_path' => 'avatars/a.jpg']);
        $image = (new ProductImage)->forceFill(['path' => 'products/a.jpg']);

        $this->assertSame('/storage/avatars/a.jpg', $user->avatarUrl());
        $this->assertSame('/storage/products/a.jpg', $image->url);
        $this->assertSame('/storage/brands/logos/a.png', Brand::mediaUrl('brands/logos/a.png'));
    }

    public function test_brand_schema_logo_stays_absolute(): void
    {
        $brand = (new Brand)->forceFill(['name' => 'Acme', 'slug' => 'acme', 'logo_path' => 'brands/logos/a.png']);

        $this->assertSame(url('/storage/brands/logos/a.png'), app(BrandService::class)->schema($brand)['logo']);
    }
}
