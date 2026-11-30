set -euo pipefail

fail() { echo "XATO: $1" >&2; echo "Hech narsa o'zgartirilmadi yoki skript to'xtadi: Fix 4 (location avtomatik)" >&2; exit 1; }
has() { [ -f "$1" ] || fail "$1 topilmadi"; NEEDLE="$2" perl -0777 -e 'open my $f, "<", $ARGV[0] or exit 2; my $c = <$f>; exit(index($c, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$1" || fail "$1: kutilgan joy topilmadi (fayl boshqacha)"; }
same() { [ -f "$1" ] || fail "$1 topilmadi"; [ "$(shasum -a 256 "$1" | cut -d' ' -f1)" = "$2" ] || fail "$1 o'zgargan, ustidan yozilmaydi"; }
swap() { OLD="$2" NEW="$3" perl -0pi -e '$found ||= s/\Q$ENV{OLD}\E/$ENV{NEW}/; END { die "Anchor topilmadi\n" unless $found }' "$1" || fail "$1"; }

[ -f artisan ] && [ -f composer.json ] || fail "Skriptni loyiha ildizida yurgizing (artisan turgan papka)"

if [ -f tests/Feature/LocationAutoTest.php ]; then echo "Fix 4 (location avtomatik): allaqachon qo'llangan."; exit 0; fi

IFS= read -r -d '' OLD1 <<'EOF' || true
LOCATION_USER_AGENT="FoodMart/1.0 (you@example.com)"
SUPPORT_EMAIL=
EOF
IFS= read -r -d '' NEW1 <<'EOF' || true
LOCATION_USER_AGENT="FoodMart/1.0 (you@example.com)"
LOCATION_IP_URL=https://get.geojs.io/v1/ip/geo
SUPPORT_EMAIL=
EOF
has .env.example "$OLD1"
IFS= read -r -d '' OLD2 <<'EOF' || true
use Illuminate\Support\Str;
EOF
IFS= read -r -d '' NEW2 <<'EOF' || true
EOF
has app/Http/Controllers/LocationController.php "$OLD2"
IFS= read -r -d '' OLD3 <<'EOF' || true
    /** Brauzer joylashuvni aniqlay olmaganda foydalanuvchi shaharni o'zi yozadi. */
    public function manual(Request $request): JsonResponse
EOF
IFS= read -r -d '' NEW3 <<'EOF' || true
    /** Qurilma joylashuvni topa olmaganda: IP bo'yicha taxminiy shahar. */
    public function approximate(Request $request, LocationService $locations): JsonResponse
EOF
has app/Http/Controllers/LocationController.php "$OLD3"
IFS= read -r -d '' OLD4 <<'EOF' || true
        $data = $request->validate(['city' => ['required', 'string', 'min:2', 'max:60']]);
EOF
IFS= read -r -d '' NEW4 <<'EOF' || true
        $name = $locations->fromIp($request->ip());
EOF
has app/Http/Controllers/LocationController.php "$OLD4"
IFS= read -r -d '' OLD5 <<'EOF' || true
        $name = Str::limit(Str::squish($data['city']), (int) config('location.label_max'), '…');
EOF
IFS= read -r -d '' NEW5 <<'EOF' || true
        if ($name === null) {
            return response()->json(['message' => 'Could not detect your city. Please try again.'], 422);
        }
EOF
has app/Http/Controllers/LocationController.php "$OLD5"
IFS= read -r -d '' OLD6 <<'EOF' || true
            Cache::put($key, $name, config('location.cache_ttl'));
        }
EOF
IFS= read -r -d '' NEW6 <<'EOF' || true
            Cache::put($key, $name, config('location.cache_ttl'));
        }

        return $name;
    }

    /**
     * IP manzil bo'yicha taxminiy shahar (provayder: GeoJS). Aniqligi shahar darajasida, VPN yoqilgan bo'lsa
     * VPN joylashuvi chiqadi.
     */
    public function fromIp(?string $ip): ?string
    {
        $base = rtrim((string) config('location.ip_url'), '/');

        if ($base === '') {
            return null;
        }

        $public = filter_var((string) $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

        // Lokal ishlatishda so'rov Docker yoki localhost manzilidan keladi: provayder tashqi IP ni o'zi aniqlaydi.
        // Serverda esa bu server joylashuvini ko'rsatib qo'yardi, shuning uchun faqat local muhitda.
        if (! $public && ! app()->environment('local', 'testing')) {
            return null;
        }

        $key = $public ? 'location:ip:'.md5((string) $ip) : null;
        $cached = $key ? Cache::get($key) : null;

        if (is_string($cached)) {
            return $cached;
        }

        try {
            $response = Http::acceptJson()->timeout(5)->get($public ? "{$base}/{$ip}.json" : "{$base}.json");
        } catch (ConnectionException) {
            Log::warning('IP location lookup failed: could not connect.');

            return null;
        }

        if (! $response->successful()) {
            Log::warning('IP location lookup failed.', ['status' => $response->status()]);

            return null;
        }

        $name = $this->shorten(array_filter([
            'city' => $response->json('city'),
            'state' => $response->json('region'),
            'country' => $response->json('country'),
            'country_code' => $response->json('country_code'),
        ]));

        if ($key && $name !== null) {
            Cache::put($key, $name, 3600);
        }
EOF
has app/Services/LocationService.php "$OLD6"
IFS= read -r -d '' OLD7 <<'EOF' || true

    /* Bir xil hudud (koordinata ~1 km ga yaxlitlanadi) uchun javob keshi, soniyada. */
EOF
IFS= read -r -d '' NEW7 <<'EOF' || true

    /* Qurilma joylashuvni topa olmaganda IP bo'yicha shahar. Bo'sh qoldirilsa o'chadi. */
    'ip_url' => env('LOCATION_IP_URL', 'https://get.geojs.io/v1/ip/geo'),

    /* Bir xil hudud (koordinata ~1 km ga yaxlitlanadi) uchun javob keshi, soniyada. */
EOF
has config/location.php "$OLD7"
IFS= read -r -d '' OLD8 <<'EOF' || true
        fail(reasons[err.code] || 'Could not get your location.');
EOF
IFS= read -r -d '' NEW8 <<'EOF' || true
        fail(reasons[err.code] || 'Could not get your location.', err.code);
EOF
has public/js/core.js "$OLD8"
IFS= read -r -d '' OLD9 <<'EOF' || true
      toast('Location updated: ' + data.name);
EOF
IFS= read -r -d '' NEW9 <<'EOF' || true
      toast((body ? 'Location updated: ' : 'Approximate location: ') + data.name);
EOF
has public/js/header-actions.js "$OLD9"
IFS= read -r -d '' OLD10 <<'EOF' || true
    // Avtomatik aniqlab bo'lmasa, sababi aytiladi va shaharni qo'lda yozish mumkin.
    async function manual(reason) {
      const city = (window.prompt(reason + '\n\nType your city instead:') || '').trim();
      if (!city) {
EOF
IFS= read -r -d '' NEW10 <<'EOF' || true
    // Qurilma joylashuvni topa olmasa, shahar internet manzili (IP) bo'yicha aniqlanadi. Hech narsa so'ralmaydi.
    async function approximate(reason) {
      try {
        await save(btn.dataset.approximateUrl);
      } catch (e) {
EOF
has public/js/header-actions.js "$OLD10"
IFS= read -r -d '' OLD11 <<'EOF' || true
        return;
      }
      try {
        await save(btn.dataset.manualUrl, { city });
      } catch (e) {
        toast(e.message, 'error');
EOF
IFS= read -r -d '' NEW11 <<'EOF' || true
      } finally {
        busy(false);
EOF
has public/js/header-actions.js "$OLD11"
IFS= read -r -d '' OLD12 <<'EOF' || true
            await save(btn.dataset.url, { lat: pos.coords.latitude, lng: pos.coords.longitude });
          } catch (e) {
            await manual(e.message);
          } finally {
            busy(false);
EOF
IFS= read -r -d '' NEW12 <<'EOF' || true
            await save(btn.dataset.url, { lat: pos.coords.latitude, lng: pos.coords.longitude });
            busy(false);
          } catch (e) {
            await approximate(e.message);
EOF
has public/js/header-actions.js "$OLD12"
IFS= read -r -d '' OLD13 <<'EOF' || true
        async (reason) => {
          busy(false);
          await manual(reason);
EOF
IFS= read -r -d '' NEW13 <<'EOF' || true
        (reason, code) => {
          // Foydalanuvchi ruxsatni rad etgan bo'lsa, boshqa yo'l bilan ham aniqlanmaydi.
          if (code === 1) {
            busy(false);
            toast(reason, 'error');
            return;
          }
          approximate(reason);
EOF
has public/js/header-actions.js "$OLD13"
IFS= read -r -d '' OLD14 <<'EOF' || true
<button type="button" id="location-btn" data-url="{{ route('location.resolve', [], false) }}" data-manual-url="{{ route('location.manual', [], false) }}" title="Update my location" aria-label="Update my location" class="water-ripple-target group flex items-center gap-1.5 rounded-full px-3 py-1 hover:bg-white/5 hover:text-text-crisp transition-colors cursor-pointer">
EOF
IFS= read -r -d '' NEW14 <<'EOF' || true
<button type="button" id="location-btn" data-url="{{ route('location.resolve', [], false) }}" data-approximate-url="{{ route('location.approximate', [], false) }}" title="Update my location" aria-label="Update my location" class="water-ripple-target group flex items-center gap-1.5 rounded-full px-3 py-1 hover:bg-white/5 hover:text-text-crisp transition-colors cursor-pointer">
EOF
has resources/views/partials/announcement-bar.blade.php "$OLD14"
IFS= read -r -d '' OLD15 <<'EOF' || true
Route::post('/location/manual', [LocationController::class, 'manual'])->middleware('throttle:10,1,location-manual')->name('location.manual');
EOF
IFS= read -r -d '' NEW15 <<'EOF' || true
Route::post('/location/approximate', [LocationController::class, 'approximate'])->middleware('throttle:10,1,location-ip')->name('location.approximate');
EOF
has routes/web.php "$OLD15"
[ ! -e tests/Feature/LocationAutoTest.php ] || fail "tests/Feature/LocationAutoTest.php allaqachon mavjud"
[ -f tests/Feature/LocationFallbackTest.php ] || fail "tests/Feature/LocationFallbackTest.php topilmadi"

swap .env.example "$OLD1" "$NEW1"
swap app/Http/Controllers/LocationController.php "$OLD2" "$NEW2"
swap app/Http/Controllers/LocationController.php "$OLD3" "$NEW3"
swap app/Http/Controllers/LocationController.php "$OLD4" "$NEW4"
swap app/Http/Controllers/LocationController.php "$OLD5" "$NEW5"
swap app/Services/LocationService.php "$OLD6" "$NEW6"
swap config/location.php "$OLD7" "$NEW7"
swap public/js/core.js "$OLD8" "$NEW8"
swap public/js/header-actions.js "$OLD9" "$NEW9"
swap public/js/header-actions.js "$OLD10" "$NEW10"
swap public/js/header-actions.js "$OLD11" "$NEW11"
swap public/js/header-actions.js "$OLD12" "$NEW12"
swap public/js/header-actions.js "$OLD13" "$NEW13"
swap resources/views/partials/announcement-bar.blade.php "$OLD14" "$NEW14"
swap routes/web.php "$OLD15" "$NEW15"
rm tests/Feature/LocationFallbackTest.php
mkdir -p tests/Feature
cat > tests/Feature/LocationAutoTest.php <<'EOF'
<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocationAutoTest extends TestCase
{
    use RefreshDatabase;

    private function fakeIpProvider(): void
    {
        Http::fake(['get.geojs.io/*' => Http::response(['city' => 'Tashkent', 'country' => 'Uzbekistan', 'country_code' => 'UZ'])]);
    }

    public function test_city_is_detected_from_the_ip_without_asking_anything(): void
    {
        $this->fakeIpProvider();

        $this->postJson('/location/approximate')->assertOk()->assertJson(['name' => 'Tashkent, UZ']);
        $this->get('/')->assertOk()->assertSee('Tashkent, UZ');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://get.geojs.io/v1/ip/geo.json');
    }

    public function test_a_public_visitor_ip_is_looked_up(): void
    {
        $this->fakeIpProvider();

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])->postJson('/location/approximate')->assertOk();

        Http::assertSent(fn (Request $r) => $r->url() === 'https://get.geojs.io/v1/ip/geo/8.8.8.8.json');
    }

    public function test_provider_failure_returns_an_error(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);

        $this->postJson('/location/approximate')->assertUnprocessable();
    }

    public function test_ip_lookup_can_be_disabled(): void
    {
        Http::fake();
        config(['location.ip_url' => '']);

        $this->postJson('/location/approximate')->assertUnprocessable();

        Http::assertNothingSent();
    }

    public function test_location_urls_are_relative_so_https_tunnels_work(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-url="/location/resolve"', false)
            ->assertSee('data-approximate-url="/location/approximate"', false);
    }

    public function test_location_check_reports_a_blocked_provider(): void
    {
        Http::fake(['*' => Http::response('blocked', 403)]);

        $this->artisan('location:check')->expectsOutputToContain('HTTP 403')->assertFailed();
    }

    public function test_location_check_succeeds(): void
    {
        Http::fake(['*' => Http::response(['display_name' => 'Tashkent, Uzbekistan'])]);

        $this->artisan('location:check')->expectsOutputToContain('Tashkent')->assertSuccessful();
    }
}
EOF

rmdir tests/Feature 2>/dev/null || true
echo "Fix 4 (location avtomatik): tayyor (10 fayl)."
