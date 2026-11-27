set -euo pipefail

fail() { echo "XATO: $1" >&2; echo "Hech narsa o'zgartirilmadi yoki skript to'xtadi: 1-bosqich (topilgan xatolar)" >&2; exit 1; }
has() { [ -f "$1" ] || fail "$1 topilmadi"; NEEDLE="$2" perl -0777 -e 'open my $f, "<", $ARGV[0] or exit 2; my $c = <$f>; exit(index($c, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$1" || fail "$1: kutilgan joy topilmadi (fayl boshqacha)"; }
same() { [ -f "$1" ] || fail "$1 topilmadi"; [ "$(shasum -a 256 "$1" | cut -d' ' -f1)" = "$2" ] || fail "$1 o'zgargan, ustidan yozilmaydi"; }
swap() { OLD="$2" NEW="$3" perl -0pi -e '$found ||= s/\Q$ENV{OLD}\E/$ENV{NEW}/; END { die "Anchor topilmadi\n" unless $found }' "$1" || fail "$1"; }

[ -f artisan ] && [ -f composer.json ] || fail "Skriptni loyiha ildizida yurgizing (artisan turgan papka)"

if [ -f tests/Feature/ReviewFixesTest.php ]; then echo "1-bosqich (topilgan xatolar): allaqachon qo'llangan."; exit 0; fi

IFS= read -r -d '' OLD1 <<'EOF' || true
        [$bytes, $ext] = $this->reencode($contents) ?? [$contents, $this->safeExtension($file)];
EOF
IFS= read -r -d '' NEW1 <<'EOF' || true

        return $this->storeContents($user, $contents, $this->safeExtension($file));
    }

    /** Fayl mazmunidan saqlaydi (Telegram bot yuborgan rasm uchun ham). */
    public function storeContents(User $user, string $contents, string $fallbackExtension = 'jpg'): string
    {
        [$bytes, $ext] = $this->reencode($contents) ?? [$contents, $fallbackExtension];
EOF
has app/Services/AvatarService.php "$OLD1"
IFS= read -r -d '' OLD2 <<'EOF' || true

        $w = imagesx($src);
EOF
IFS= read -r -d '' NEW2 <<'EOF' || true

        $src = $this->orient($src, $contents);

        $w = imagesx($src);
EOF
has app/Services/AvatarService.php "$OLD2"
IFS= read -r -d '' OLD3 <<'EOF' || true

    private function safeExtension(UploadedFile $file): string
EOF
IFS= read -r -d '' NEW3 <<'EOF' || true

    /** Telefon rasmlaridagi EXIF burilishi qo'llanadi, aks holda rasm yonboshlab qoladi. */
    private function orient(\GdImage $image, string $contents): \GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($contents, "\xFF\xD8")) {
            return $image;
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        $orientation = (int) ($exif['Orientation'] ?? 1);

        // imagerotate soat miliga TESKARI buradi.
        $angle = match ($orientation) {
            3 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0) ?: $image;
        }

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    private function safeExtension(UploadedFile $file): string
EOF
has app/Services/AvatarService.php "$OLD3"
IFS= read -r -d '' OLD4 <<'EOF' || true
            ->whereNull('parent_id')
            ->with('user:id,name')
            ->latest()
EOF
IFS= read -r -d '' NEW4 <<'EOF' || true
            ->whereNull('parent_id')
            ->with('user:id,name,avatar_path')
            ->latest()
EOF
has app/Services/CommentService.php "$OLD4"
IFS= read -r -d '' OLD5 <<'EOF' || true
                ->with('user:id,name')
EOF
IFS= read -r -d '' NEW5 <<'EOF' || true
                ->with('user:id,name,avatar_path')
EOF
has app/Services/CommentService.php "$OLD5"
[ -f public/css/themes.css ] || fail "public/css/themes.css topilmadi"
IFS= read -r -d '' OLD6 <<'EOF' || true
    isEnabled: () => running,
  };
EOF
IFS= read -r -d '' NEW6 <<'EOF' || true
    isEnabled: () => running,
    /* Saqlangan tanlovni o'chirib, standart holatga qaytaradi. */
    reset: () => {
      try { localStorage.removeItem(STORAGE_KEY); } catch (e) { /* storage blocked */ }
      if (wantOn()) start(); else stop();
      syncButton();
      window.dispatchEvent(new CustomEvent('fm:cursor'));
    },
  };
EOF
has public/js/cursor.js "$OLD6"
IFS= read -r -d '' OLD7 <<'EOF' || true
    try { localStorage.removeItem('fm_cursor'); } catch (e) { /* bloklangan */ }
EOF
IFS= read -r -d '' NEW7 <<'EOF' || true
    if (window.FoodMartCursor) window.FoodMartCursor.reset();
EOF
has public/js/pages/settings.js "$OLD7"
IFS= read -r -d '' OLD8 <<'EOF' || true
<aside aria-label="Shopping Cart Drawer" class="fixed inset-y-0 right-0 w-full max-w-lg bg-[#0f1311] border-l border-white/10 shadow-[0_0_70px_rgba(0,0,0,0.9)] z-50 flex flex-col transition-transform duration-300 ease-out translate-x-full" id="cart-drawer">
EOF
IFS= read -r -d '' NEW8 <<'EOF' || true
<aside aria-label="Shopping Cart Drawer" class="fixed inset-y-0 right-0 w-full max-w-lg bg-surface-obsidian border-l border-white/10 shadow-[0_0_70px_rgba(0,0,0,0.9)] z-50 flex flex-col transition-transform duration-300 ease-out translate-x-full" id="cart-drawer">
EOF
has resources/views/partials/cart-drawer.blade.php "$OLD8"
IFS= read -r -d '' OLD9 <<'EOF' || true
    <div class="relative z-10 px-6 py-5 border-b border-white/10 bg-[#090b0a]/85 backdrop-blur-xl flex items-center justify-between">
EOF
IFS= read -r -d '' NEW9 <<'EOF' || true
    <div class="relative z-10 px-6 py-5 border-b border-white/10 bg-surface-carbon/85 backdrop-blur-xl flex items-center justify-between">
EOF
has resources/views/partials/cart-drawer.blade.php "$OLD9"
IFS= read -r -d '' OLD10 <<'EOF' || true
    <div class="relative z-10 p-6 border-t border-white/10 bg-[#090b0a]/95 backdrop-blur-xl space-y-4" id="cart-footer">
EOF
IFS= read -r -d '' NEW10 <<'EOF' || true
    <div class="relative z-10 p-6 border-t border-white/10 bg-surface-carbon/95 backdrop-blur-xl space-y-4" id="cart-footer">
EOF
has resources/views/partials/cart-drawer.blade.php "$OLD10"
IFS= read -r -d '' OLD11 <<'EOF' || true
            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-primary/15 font-display font-bold text-primary" aria-hidden="true">{{ mb_strtoupper(mb_substr($author, 0, 1)) }}</span>
EOF
IFS= read -r -d '' NEW11 <<'EOF' || true
            <span class="flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-full bg-primary/15 font-display font-bold text-primary" aria-hidden="true">
                @if ($comment->user?->avatarUrl())
                    <img src="{{ $comment->user->avatarUrl() }}" alt="" class="h-full w-full object-cover" loading="lazy">
                @else
                    {{ mb_strtoupper(mb_substr($author, 0, 1)) }}
                @endif
            </span>
EOF
has resources/views/partials/comment-node.blade.php "$OLD11"
IFS= read -r -d '' OLD12 <<'EOF' || true
<aside aria-label="Liked Products Drawer" class="fixed inset-y-0 right-0 w-full max-w-md bg-[#0f1311] border-l border-white/10 shadow-[0_0_60px_rgba(0,0,0,0.85)] z-50 flex flex-col transition-transform duration-300 ease-out translate-x-full" id="wishlist-drawer">
EOF
IFS= read -r -d '' NEW12 <<'EOF' || true
<aside aria-label="Liked Products Drawer" class="fixed inset-y-0 right-0 w-full max-w-md bg-surface-obsidian border-l border-white/10 shadow-[0_0_60px_rgba(0,0,0,0.85)] z-50 flex flex-col transition-transform duration-300 ease-out translate-x-full" id="wishlist-drawer">
EOF
has resources/views/partials/wishlist-drawer.blade.php "$OLD12"
IFS= read -r -d '' OLD13 <<'EOF' || true
    <div class="relative z-10 px-6 py-5 border-b border-white/10 bg-[#090b0a]/75 backdrop-blur-xl flex items-center justify-between">
EOF
IFS= read -r -d '' NEW13 <<'EOF' || true
    <div class="relative z-10 px-6 py-5 border-b border-white/10 bg-surface-carbon/75 backdrop-blur-xl flex items-center justify-between">
EOF
has resources/views/partials/wishlist-drawer.blade.php "$OLD13"
IFS= read -r -d '' OLD14 <<'EOF' || true
    <div class="relative z-10 p-6 border-t border-white/10 bg-[#090b0a]/90 backdrop-blur-xl space-y-3" id="wishlist-footer">
EOF
IFS= read -r -d '' NEW14 <<'EOF' || true
    <div class="relative z-10 p-6 border-t border-white/10 bg-surface-carbon/90 backdrop-blur-xl space-y-3" id="wishlist-footer">
EOF
has resources/views/partials/wishlist-drawer.blade.php "$OLD14"
[ ! -e tests/Feature/ReviewFixesTest.php ] || fail "tests/Feature/ReviewFixesTest.php allaqachon mavjud"

swap app/Services/AvatarService.php "$OLD1" "$NEW1"
swap app/Services/AvatarService.php "$OLD2" "$NEW2"
swap app/Services/AvatarService.php "$OLD3" "$NEW3"
swap app/Services/CommentService.php "$OLD4" "$NEW4"
swap app/Services/CommentService.php "$OLD5" "$NEW5"
cat >> public/css/themes.css <<'EOF'

/* Primary fonli tugma ustiga borilganda matn qora qoladi (.text-primary qoidasidan ustun bo'lsin) */
html[data-tone="light"] .hover\:text-black:hover { color: #000; }
html[data-theme="lavender"] .hover\:bg-emerald-400:hover { background-color: rgb(196 181 253); }
html[data-tone="light"] .hover\:text-emerald-300:hover { color: rgb(var(--c-primary-ink)); }
html[data-tone="light"] .hover\:text-red-300:hover,
html[data-tone="light"] .hover\:text-red-400:hover { color: rgb(185 28 28); }
EOF

swap public/js/cursor.js "$OLD6" "$NEW6"
swap public/js/pages/settings.js "$OLD7" "$NEW7"
swap resources/views/partials/cart-drawer.blade.php "$OLD8" "$NEW8"
swap resources/views/partials/cart-drawer.blade.php "$OLD9" "$NEW9"
swap resources/views/partials/cart-drawer.blade.php "$OLD10" "$NEW10"
swap resources/views/partials/comment-node.blade.php "$OLD11" "$NEW11"
swap resources/views/partials/wishlist-drawer.blade.php "$OLD12" "$NEW12"
swap resources/views/partials/wishlist-drawer.blade.php "$OLD13" "$NEW13"
swap resources/views/partials/wishlist-drawer.blade.php "$OLD14" "$NEW14"
mkdir -p tests/Feature
cat > tests/Feature/ReviewFixesTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CommentService;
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
EOF

echo "1-bosqich (topilgan xatolar): tayyor (9 fayl)."
