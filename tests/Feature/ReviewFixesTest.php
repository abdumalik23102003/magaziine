<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Catalog\CommentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_drawers_follow_the_theme(): void
    {
        $this->get('/')->assertOk()->assertDontSee('bg-[#0f1311]', false)->assertDontSee('bg-[#090b0a]', false);
        $this->assertStringContainsString('.hover\:text-black:hover', file_get_contents(public_path('css/themes.css')));
    }

    public function test_comments_show_the_author_photo(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['avatar_path' => 'avatars/me.webp'])->save();
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->create(['stock' => 3]);
        app(CommentService::class)->add($user, $product, 'Nice', 4);

        $this->get(route('products.show', $product->slug))->assertOk()->assertSee('avatars/me.webp', false);
    }

    public function test_rotated_phone_photos_are_stored_upright(): void
    {
        if (! function_exists('exif_read_data') || ! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('exif and gd are required.');
        }

        Storage::fake('public');
        $user = User::factory()->create();

        // Yuqori yarmi qizil, pasti ko'k; EXIF 6 = 90° soat mili bo'yicha burib ko'rsatilsin.
        $image = imagecreatetruecolor(400, 400);
        imagefilledrectangle($image, 0, 0, 399, 199, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 0, 200, 399, 399, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $this->actingAs($user)->post('/settings/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('phone.jpg', $jpeg),
        ])->assertSessionHasNoErrors();

        $stored = imagecreatefromstring(Storage::disk('public')->get($user->refresh()->avatar_path));
        $right = imagecolorsforindex($stored, imagecolorat($stored, 230, 128));
        $left = imagecolorsforindex($stored, imagecolorat($stored, 25, 128));

        $this->assertGreaterThan(200, $right['red']);
        $this->assertGreaterThan(200, $left['blue']);
    }
}
