<?php

namespace Tests\Unit;

use App\Support\MapLink;
use PHPUnit\Framework\TestCase;

class MapLinkTest extends TestCase
{
    public function test_point_opens_yandex_with_longitude_first(): void
    {
        $this->assertSame('https://yandex.uz/maps/?pt=69.240562,41.311081&z=17&l=map', MapLink::point('41.311081', '69.240562'));
        $this->assertNull(MapLink::point(null, '69.2'));
    }

    public function test_search_falls_back_to_address_text(): void
    {
        $this->assertSame('https://yandex.uz/maps/?text=Chilonzor+9', MapLink::search(' Chilonzor 9 '));
        $this->assertNull(MapLink::search('  '));
    }

    public function test_tel_strips_formatting(): void
    {
        $this->assertSame('tel:+998901234567', MapLink::tel('+998 (90) 123-45-67'));
        $this->assertNull(MapLink::tel(null));
        $this->assertNull(MapLink::tel(' - '));
    }
}
