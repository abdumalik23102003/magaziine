#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida ishga tushiring"; exit 1; }

replace() {
    local file="$1"
    export OLD="$2" NEW="$3"
    if grep -qF -- "$NEW" "$file"; then
        echo "o'zgartirilgan: $file"
        return 0
    fi
    grep -qF -- "$OLD" "$file" || { echo "XATO: anchor topilmadi: $file"; exit 1; }
    perl -0pi -e 's/\Q$ENV{OLD}\E/$ENV{NEW}/' "$file"
    echo "yangilandi: $file"
}

replace config/filesystems.php \
    "'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage'," \
    "'url' => '/storage',"

replace app/Services/BrandService.php \
    "'logo' => \$brand->logo_url," \
    "'logo' => \$brand->logo_url ? url(\$brand->logo_url) : null,"

cat > tests/Feature/MediaUrlTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\BrandService;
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
EOF

./vendor/bin/sail artisan config:clear
echo "Tayyor"
