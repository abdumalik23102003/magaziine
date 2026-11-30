set -euo pipefail

fail() { echo "XATO: $1" >&2; echo "Hech narsa o'zgartirilmadi yoki skript to'xtadi: Fix 1 (location)" >&2; exit 1; }
has() { [ -f "$1" ] || fail "$1 topilmadi"; NEEDLE="$2" perl -0777 -e 'open my $f, "<", $ARGV[0] or exit 2; my $c = <$f>; exit(index($c, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$1" || fail "$1: kutilgan joy topilmadi (fayl boshqacha)"; }
same() { [ -f "$1" ] || fail "$1 topilmadi"; [ "$(shasum -a 256 "$1" | cut -d' ' -f1)" = "$2" ] || fail "$1 o'zgargan, ustidan yozilmaydi"; }
swap() { OLD="$2" NEW="$3" perl -0pi -e '$found ||= s/\Q$ENV{OLD}\E/$ENV{NEW}/; END { die "Anchor topilmadi\n" unless $found }' "$1" || fail "$1"; }

[ -f artisan ] && [ -f composer.json ] || fail "Skriptni loyiha ildizida yurgizing (artisan turgan papka)"

if [ -f tests/Feature/LocationFallbackTest.php ]; then echo "Fix 1 (location): allaqachon qo'llangan."; exit 0; fi

[ ! -e app/Console/Commands/LocationCheckCommand.php ] || fail "app/Console/Commands/LocationCheckCommand.php allaqachon mavjud"
IFS= read -r -d '' OLD1 <<'EOF' || true
use Illuminate\Http\JsonResponse;

EOF
IFS= read -r -d '' NEW1 <<'EOF' || true
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

EOF
has app/Http/Controllers/LocationController.php "$OLD1"
IFS= read -r -d '' OLD2 <<'EOF' || true
    }
}
EOF
IFS= read -r -d '' NEW2 <<'EOF' || true
    }

    /** Brauzer joylashuvni aniqlay olmaganda foydalanuvchi shaharni o'zi yozadi. */
    public function manual(Request $request): JsonResponse
    {
        $data = $request->validate(['city' => ['required', 'string', 'min:2', 'max:60']]);

        $name = Str::limit(Str::squish($data['city']), (int) config('location.label_max'), '…');

        $request->session()->put('location', $name);

        return response()->json(['name' => $name]);
    }
}
EOF
has app/Http/Controllers/LocationController.php "$OLD2"
IFS= read -r -d '' OLD3 <<'EOF' || true
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
EOF
IFS= read -r -d '' NEW3 <<'EOF' || true
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
EOF
has app/Services/Geocoding/NominatimGeocoder.php "$OLD3"
IFS= read -r -d '' OLD4 <<'EOF' || true
        } catch (ConnectionException|RequestException $e) {
            throw GeocodingException::unavailable($e);
EOF
IFS= read -r -d '' NEW4 <<'EOF' || true
        } catch (ConnectionException|RequestException $e) {
            // Xato matni logga yozilmaydi: ichida so'rov manzili va API kaliti bo'lishi mumkin.
            Log::warning('Geocoding request failed.', ['status' => $e instanceof RequestException ? $e->response->status() : null]);

            throw GeocodingException::unavailable($e);
EOF
has app/Services/Geocoding/NominatimGeocoder.php "$OLD4"
IFS= read -r -d '' OLD5 <<'EOF' || true
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
EOF
IFS= read -r -d '' NEW5 <<'EOF' || true
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
EOF
has app/Services/LocationService.php "$OLD5"
IFS= read -r -d '' OLD6 <<'EOF' || true
        } catch (ConnectionException) {
            return null;
EOF
IFS= read -r -d '' NEW6 <<'EOF' || true
        } catch (ConnectionException) {
            Log::warning('Location lookup failed: could not connect. Run: php artisan location:check');

            return null;
EOF
has app/Services/LocationService.php "$OLD6"
IFS= read -r -d '' OLD7 <<'EOF' || true
        if (! $response->successful()) {
            return null;
EOF
IFS= read -r -d '' NEW7 <<'EOF' || true
        if (! $response->successful()) {
            Log::warning('Location lookup failed.', ['status' => $response->status()]);

            return null;
EOF
has app/Services/LocationService.php "$OLD7"
IFS= read -r -d '' OLD8 <<'EOF' || true

  fm.toast = function (message, type) {
EOF
IFS= read -r -d '' NEW8 <<'EOF' || true

  // Brauzer joylashuvi: avval aniq usul, u ishlamasa taxminiy (Wi-Fi/tarmoq) usul bilan qayta urinadi.
  fm.locate = function (done, fail) {
    if (!window.isSecureContext) {
      fail('Location works only on https:// or http://localhost. Open the site that way.');
      return;
    }
    if (!navigator.geolocation) {
      fail('Your browser does not support geolocation.');
      return;
    }

    const reasons = {
      1: 'Location permission is blocked. Allow it for this site in your browser settings.',
      2: 'Your device could not find its position. Turn on Location Services (macOS: System Settings, Privacy & Security, Location Services) and Wi-Fi.',
      3: 'The location request timed out.',
    };
    const ask = (precise) => navigator.geolocation.getCurrentPosition(
      done,
      (err) => {
        if (precise && err.code !== 1) {
          ask(false);
          return;
        }
        console.error('Geolocation error:', err.code, err.message);
        fail(reasons[err.code] || 'Could not get your location.');
      },
      { enableHighAccuracy: precise, timeout: precise ? 8000 : 15000, maximumAge: precise ? 60000 : 600000 }
    );
    ask(true);
  };

  fm.toast = function (message, type) {
EOF
has public/js/core.js "$OLD8"
IFS= read -r -d '' OLD9 <<'EOF' || true
    btn.addEventListener('click', () => {
      if (!navigator.geolocation) {
        toast('Your browser does not support geolocation.', 'error');
EOF
IFS= read -r -d '' NEW9 <<'EOF' || true
    async function save(url, body) {
      const data = await window.FoodMart.api('POST', url, body);
      if (label) label.textContent = data.name;
      write(data.name);
      toast('Location updated: ' + data.name);
    }

    // Avtomatik aniqlab bo'lmasa, sababi aytiladi va shaharni qo'lda yozish mumkin.
    async function manual(reason) {
      const city = (window.prompt(reason + '\n\nType your city instead:') || '').trim();
      if (!city) {
        toast(reason, 'error');
EOF
has public/js/header-actions.js "$OLD9"
IFS= read -r -d '' OLD10 <<'EOF' || true
      }

      busy(true);
      navigator.geolocation.getCurrentPosition(
EOF
IFS= read -r -d '' NEW10 <<'EOF' || true
      }
      try {
        await save(btn.dataset.manualUrl, { city });
      } catch (e) {
        toast(e.message, 'error');
      }
    }

    btn.addEventListener('click', () => {
      busy(true);
      window.FoodMart.locate(
EOF
has public/js/header-actions.js "$OLD10"
IFS= read -r -d '' OLD11 <<'EOF' || true
            const data = await window.FoodMart.api('POST', btn.dataset.url, {
              lat: pos.coords.latitude,
              lng: pos.coords.longitude,
            });
            if (label) label.textContent = data.name;
            write(data.name);
            toast('Location updated: ' + data.name);
EOF
IFS= read -r -d '' NEW11 <<'EOF' || true
            await save(btn.dataset.url, { lat: pos.coords.latitude, lng: pos.coords.longitude });
EOF
has public/js/header-actions.js "$OLD11"
IFS= read -r -d '' OLD12 <<'EOF' || true
            toast(e.message, 'error');
EOF
IFS= read -r -d '' NEW12 <<'EOF' || true
            await manual(e.message);
EOF
has public/js/header-actions.js "$OLD12"
IFS= read -r -d '' OLD13 <<'EOF' || true
          (err) => {
              busy(false);

              console.error('Geolocation error:', {
                  code: err.code,
                  message: err.message,
              });

              const messages = {
                  1: 'Location permission denied. Allow it in your browser settings.',
                  2: 'Position unavailable: ' + err.message,
                  3: 'Location request timed out. Try again.',
              };

              toast(messages[err.code] || `Location error ${err.code}: ${err.message}`, 'error');
          },
        { enableHighAccuracy: false, timeout: 8000, maximumAge: 300000 }
EOF
IFS= read -r -d '' NEW13 <<'EOF' || true
        async (reason) => {
          busy(false);
          await manual(reason);
        }
EOF
has public/js/header-actions.js "$OLD13"
IFS= read -r -d '' OLD14 <<'EOF' || true
  if (locateBtn && 'geolocation' in navigator) {
EOF
IFS= read -r -d '' NEW14 <<'EOF' || true
  if (locateBtn && window.FoodMart && window.FoodMart.locate) {
EOF
has public/js/pages/checkout-map.js "$OLD14"
IFS= read -r -d '' OLD15 <<'EOF' || true
      navigator.geolocation.getCurrentPosition(
        function (pos) { setPoint(pos.coords.latitude, pos.coords.longitude, { view: true, zoom: 17, reverse: true }); },
        function () { setStatus('We could not get your location. Tap the map or search for your address instead.', 'error'); },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
EOF
IFS= read -r -d '' NEW15 <<'EOF' || true
      locateBtn.disabled = true;
      window.FoodMart.locate(
        function (pos) {
          locateBtn.disabled = false;
          setPoint(pos.coords.latitude, pos.coords.longitude, { view: true, zoom: 17, reverse: true });
        },
        function (reason) {
          locateBtn.disabled = false;
          setStatus(reason + ' You can also tap the map or search for your address.', 'error');
        }
EOF
has public/js/pages/checkout-map.js "$OLD15"
IFS= read -r -d '' OLD16 <<'EOF' || true
  // Checkout: ixtiyoriy joylashuv (kuryer uchun koordinata).
EOF
IFS= read -r -d '' NEW16 <<'EOF' || true
  // Checkout: ixtiyoriy joylashuv. Telegram LocationManager (8.0+), bo'lmasa brauzer joylashuvi.
EOF
has public/js/pages/tma.js "$OLD16"
IFS= read -r -d '' OLD17 <<'EOF' || true
    locate.addEventListener('click', () => {
      if (!navigator.geolocation) {
        info.textContent = 'Location is not available on this device.';
EOF
IFS= read -r -d '' NEW17 <<'EOF' || true
    const settings = document.getElementById('tma-locate-settings');
    const manager = tg && tg.initData && tg.isVersionAtLeast('8.0') ? tg.LocationManager : null;

    const finish = (message) => {
      info.textContent = message;
      locate.disabled = false;
    };

    // Bo'sh shahar va ko'cha maydonlari koordinata bo'yicha to'ldiriladi (yozilgani o'zgarmaydi).
    async function fillAddress(lat, lng) {
      const city = document.querySelector('input[name="city"]');
      const street = document.querySelector('input[name="address"]');
      if (!city || !street || (city.value.trim() && street.value.trim())) return;

      try {
        const res = await fetch(locate.dataset.reverseUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': meta('csrf-token') },
          body: JSON.stringify({ lat, lng }),
        });
        const data = await res.json();
        if (!res.ok || !data.address) throw new Error('lookup');
        const a = data.address;
        if (!city.value.trim() && a.city) city.value = a.city;
        if (!street.value.trim()) street.value = [a.street, a.house_number].filter(Boolean).join(' ');
        info.textContent = 'Location added. Please check the address.';
      } catch (e) {
        info.textContent = 'Location added. Please type the address.';
      }
    }

    function found(lat, lng) {
      document.getElementById('delivery_lat').value = lat.toFixed(7);
      document.getElementById('delivery_lng').value = lng.toFixed(7);
      if (settings) settings.hidden = true;
      finish('Location added.');
      haptic('success');
      fillAddress(lat, lng);
    }

    function browser() {
      if (!window.isSecureContext || !navigator.geolocation) {
        finish('Location is not available here. Please type your address.');
EOF
has public/js/pages/tma.js "$OLD17"
IFS= read -r -d '' OLD18 <<'EOF' || true
      }
      locate.disabled = true;
EOF
IFS= read -r -d '' NEW18 <<'EOF' || true
      }
      const ask = (precise) => navigator.geolocation.getCurrentPosition(
        (pos) => found(pos.coords.latitude, pos.coords.longitude),
        (err) => {
          if (precise && err.code !== 1) {
            ask(false);
            return;
          }
          finish(err.code === 1
            ? 'Location permission is blocked. Allow it and try again, or type your address.'
            : 'Could not get your location. Turn on location on your device, or type your address.');
        },
        { enableHighAccuracy: precise, timeout: precise ? 8000 : 15000, maximumAge: precise ? 60000 : 600000 }
      );
      ask(true);
    }

    function telegram() {
      if (!manager.isLocationAvailable) {
        browser();
        return;
      }
      manager.getLocation((data) => {
        if (data) {
          found(data.latitude, data.longitude);
        } else if (manager.isAccessRequested && !manager.isAccessGranted && settings) {
          settings.hidden = false;
          finish('Allow location access for this bot, then press the button again.');
        } else {
          browser();
        }
      });
    }

    locate.addEventListener('click', () => {
      locate.disabled = true;
EOF
has public/js/pages/tma.js "$OLD18"
IFS= read -r -d '' OLD19 <<'EOF' || true
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          document.getElementById('delivery_lat').value = pos.coords.latitude.toFixed(7);
          document.getElementById('delivery_lng').value = pos.coords.longitude.toFixed(7);
          info.textContent = 'Location added.';
          locate.disabled = false;
        },
        () => {
          info.textContent = 'Could not get your location. Allow access and try again.';
          locate.disabled = false;
        },
        { enableHighAccuracy: true, timeout: 10000 }
      );
    });
  }
EOF
IFS= read -r -d '' NEW19 <<'EOF' || true
      if (!manager) browser();
      else if (manager.isInited) telegram();
      else manager.init(telegram);
    });
    if (settings && manager) settings.addEventListener('click', () => manager.openSettings());
  }
EOF
has public/js/pages/tma.js "$OLD19"
IFS= read -r -d '' OLD20 <<'EOF' || true
<button type="button" id="location-btn" data-url="{{ route('location.resolve') }}" title="Update my location" aria-label="Update my location" class="water-ripple-target group flex items-center gap-1.5 rounded-full px-3 py-1 hover:bg-white/5 hover:text-text-crisp transition-colors cursor-pointer">
EOF
IFS= read -r -d '' NEW20 <<'EOF' || true
<button type="button" id="location-btn" data-url="{{ route('location.resolve', [], false) }}" data-manual-url="{{ route('location.manual', [], false) }}" title="Update my location" aria-label="Update my location" class="water-ripple-target group flex items-center gap-1.5 rounded-full px-3 py-1 hover:bg-white/5 hover:text-text-crisp transition-colors cursor-pointer">
EOF
has resources/views/partials/announcement-bar.blade.php "$OLD20"
IFS= read -r -d '' OLD21 <<'EOF' || true
             data-reverse-url="{{ route('checkout.geocode.reverse') }}" data-search-url="{{ route('checkout.geocode.search') }}"></div>
EOF
IFS= read -r -d '' NEW21 <<'EOF' || true
             data-reverse-url="{{ route('checkout.geocode.reverse', [], false) }}" data-search-url="{{ route('checkout.geocode.search', [], false) }}"></div>
EOF
has resources/views/partials/checkout-map.blade.php "$OLD21"
IFS= read -r -d '' OLD22 <<'EOF' || true
    <button type="button" id="tma-locate" class="btn btn-ghost btn-small">📍 Add my location</button>
EOF
IFS= read -r -d '' NEW22 <<'EOF' || true
    <button type="button" id="tma-locate" class="btn btn-ghost btn-small" data-reverse-url="{{ route('checkout.geocode.reverse', [], false) }}">📍 Add my location</button>
    <button type="button" id="tma-locate-settings" class="btn btn-soft btn-small" hidden>Open location settings</button>
EOF
has resources/views/tma/checkout.blade.php "$OLD22"
IFS= read -r -d '' OLD23 <<'EOF' || true
Route::post('/location/resolve', [LocationController::class, 'resolve'])->middleware('throttle:10,1')->name('location.resolve');

EOF
IFS= read -r -d '' NEW23 <<'EOF' || true
Route::post('/location/resolve', [LocationController::class, 'resolve'])->middleware('throttle:10,1')->name('location.resolve');
Route::post('/location/manual', [LocationController::class, 'manual'])->middleware('throttle:10,1,location-manual')->name('location.manual');

EOF
has routes/web.php "$OLD23"
[ ! -e tests/Feature/LocationFallbackTest.php ] || fail "tests/Feature/LocationFallbackTest.php allaqachon mavjud"

mkdir -p app/Console/Commands
cat > app/Console/Commands/LocationCheckCommand.php <<'EOF'
<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Manzil xizmati (Nominatim) shu serverdan ishlayotganini tekshiradi. */
class LocationCheckCommand extends Command
{
    protected $signature = 'location:check {lat=41.2995} {lng=69.2401}';

    protected $description = 'Check that the address service answers from this server';

    public function handle(): int
    {
        $agent = (string) config('location.user_agent');

        if (str_contains($agent, 'example.com')) {
            $this->warn('LOCATION_USER_AGENT hali namunaviy. .env ga o\'z emailingizni yozing, aks holda xizmat bloklashi mumkin.');
        }

        try {
            $response = Http::withHeaders(['User-Agent' => $agent])
                ->acceptJson()
                ->timeout(8)
                ->get((string) config('location.nominatim_url'), [
                    'format' => 'jsonv2',
                    'lat' => $this->argument('lat'),
                    'lon' => $this->argument('lng'),
                    'zoom' => 10,
                ]);
        } catch (ConnectionException $e) {
            $this->error('Ulanib bo\'lmadi (internet, DNS yoki Docker tarmog\'i): '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $response->successful()) {
            $this->error('HTTP '.$response->status().': 403 bo\'lsa User-Agent bloklangan, 429 yoki 509 bo\'lsa so\'rov limiti.');

            return self::FAILURE;
        }

        $this->info('OK: '.($response->json('display_name') ?? 'javob keldi'));

        return self::SUCCESS;
    }
}
EOF

swap app/Http/Controllers/LocationController.php "$OLD1" "$NEW1"
swap app/Http/Controllers/LocationController.php "$OLD2" "$NEW2"
swap app/Services/Geocoding/NominatimGeocoder.php "$OLD3" "$NEW3"
swap app/Services/Geocoding/NominatimGeocoder.php "$OLD4" "$NEW4"
swap app/Services/LocationService.php "$OLD5" "$NEW5"
swap app/Services/LocationService.php "$OLD6" "$NEW6"
swap app/Services/LocationService.php "$OLD7" "$NEW7"
swap public/js/core.js "$OLD8" "$NEW8"
swap public/js/header-actions.js "$OLD9" "$NEW9"
swap public/js/header-actions.js "$OLD10" "$NEW10"
swap public/js/header-actions.js "$OLD11" "$NEW11"
swap public/js/header-actions.js "$OLD12" "$NEW12"
swap public/js/header-actions.js "$OLD13" "$NEW13"
swap public/js/pages/checkout-map.js "$OLD14" "$NEW14"
swap public/js/pages/checkout-map.js "$OLD15" "$NEW15"
swap public/js/pages/tma.js "$OLD16" "$NEW16"
swap public/js/pages/tma.js "$OLD17" "$NEW17"
swap public/js/pages/tma.js "$OLD18" "$NEW18"
swap public/js/pages/tma.js "$OLD19" "$NEW19"
swap resources/views/partials/announcement-bar.blade.php "$OLD20" "$NEW20"
swap resources/views/partials/checkout-map.blade.php "$OLD21" "$NEW21"
swap resources/views/tma/checkout.blade.php "$OLD22" "$NEW22"
swap routes/web.php "$OLD23" "$NEW23"
mkdir -p tests/Feature
cat > tests/Feature/LocationFallbackTest.php <<'EOF'
<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocationFallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_city_can_be_typed_when_the_browser_cannot_locate(): void
    {
        $this->postJson('/location/manual', ['city' => '  Samarkand  '])->assertOk()->assertJson(['name' => 'Samarkand']);
        $this->get('/')->assertOk()->assertSee('Samarkand');
        $this->postJson('/location/manual', ['city' => 'a'])->assertUnprocessable();
    }

    public function test_location_urls_are_relative_so_https_tunnels_work(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-url="/location/resolve"', false)
            ->assertSee('data-manual-url="/location/manual"', false);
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

echo "Fix 1 (location): tayyor (13 fayl)."
