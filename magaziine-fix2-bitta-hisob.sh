set -euo pipefail

fail() { echo "XATO: $1" >&2; echo "Hech narsa o'zgartirilmadi yoki skript to'xtadi: Fix 2 (bitta hisob va xabarnomalar)" >&2; exit 1; }
has() { [ -f "$1" ] || fail "$1 topilmadi"; NEEDLE="$2" perl -0777 -e 'open my $f, "<", $ARGV[0] or exit 2; my $c = <$f>; exit(index($c, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$1" || fail "$1: kutilgan joy topilmadi (fayl boshqacha)"; }
same() { [ -f "$1" ] || fail "$1 topilmadi"; [ "$(shasum -a 256 "$1" | cut -d' ' -f1)" = "$2" ] || fail "$1 o'zgargan, ustidan yozilmaydi"; }
swap() { OLD="$2" NEW="$3" perl -0pi -e '$found ||= s/\Q$ENV{OLD}\E/$ENV{NEW}/; END { die "Anchor topilmadi\n" unless $found }' "$1" || fail "$1"; }

[ -f artisan ] && [ -f composer.json ] || fail "Skriptni loyiha ildizida yurgizing (artisan turgan papka)"

if [ -f tests/Feature/TelegramAccountTest.php ]; then echo "Fix 2 (bitta hisob va xabarnomalar): allaqachon qo'llangan."; exit 0; fi

IFS= read -r -d '' OLD1 <<'EOF' || true
TELEGRAM_WEBAPP_URL=
TRUSTED_PROXIES=
EOF
IFS= read -r -d '' NEW1 <<'EOF' || true
TELEGRAM_WEBAPP_URL=
TELEGRAM_PUBLIC_URL=
TELEGRAM_DEFAULT_LOCALE=uz
TRUSTED_PROXIES=
EOF
has .env.example "$OLD1"
IFS= read -r -d '' OLD2 <<'EOF' || true
use App\Services\OrderService;
use App\Support\Money;
EOF
IFS= read -r -d '' NEW2 <<'EOF' || true
use App\Services\OrderService;
use App\Support\DeliveryAddress;
use App\Support\Money;
EOF
has app/Http/Controllers/CheckoutController.php "$OLD2"
IFS= read -r -d '' OLD3 <<'EOF' || true
            'address' => $this->formatAddress($data),
EOF
IFS= read -r -d '' NEW3 <<'EOF' || true
            'address' => DeliveryAddress::format($data),
EOF
has app/Http/Controllers/CheckoutController.php "$OLD3"
IFS= read -r -d '' OLD4 <<'EOF' || true
     * Buyurtmaning to'liq manzil matni. Shahar ALOHIDA oxirida qoladi: hamkor panelidagi "City" ustuni
     * (OrderItemResource) manzilning oxirgi ", " dan keyingi qismini shahar deb oladi.
     *
     * @param  array<string, mixed>  $data
     */
    private function formatAddress(array $data): string
    {
        $head = collect([
            trim($data['address'].' '.($data['house_number'] ?? '')),
            $data['apartment'] ?? null,
            ! empty($data['entrance']) ? 'entrance '.$data['entrance'] : null,
            ! empty($data['floor']) ? 'floor '.$data['floor'] : null,
            $data['district'] ?? null,
        ])->filter()->implode(', ');

        $tail = ', '.$data['city'];

        return Str::limit($head, 255 - mb_strlen($tail), '').$tail;
    }

    /**
EOF
IFS= read -r -d '' NEW4 <<'EOF' || true
EOF
has app/Http/Controllers/CheckoutController.php "$OLD4"
IFS= read -r -d '' OLD5 <<'EOF' || true
use App\Services\CartService;
EOF
IFS= read -r -d '' NEW5 <<'EOF' || true
use App\Services\OrderService;
EOF
has app/Http/Controllers/OrderController.php "$OLD5"
IFS= read -r -d '' OLD6 <<'EOF' || true
use Illuminate\Validation\ValidationException;
EOF
IFS= read -r -d '' NEW6 <<'EOF' || true
EOF
has app/Http/Controllers/OrderController.php "$OLD6"
IFS= read -r -d '' OLD7 <<'EOF' || true
        return view('pages.order', ['order' => $order->load('items')]);
    }
EOF
IFS= read -r -d '' NEW7 <<'EOF' || true
        return view('pages.order', ['order' => $order->load('items')]);
    }

    public function update(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorizeOwner($request, $order);

        $orders->updateDelivery($order, $request->only(['phone', 'city', 'address', 'note']));

        return back()->with('status', "Order {$order->number} updated.");
    }
EOF
has app/Http/Controllers/OrderController.php "$OLD7"
IFS= read -r -d '' OLD8 <<'EOF' || true
    public function reorder(Request $request, Order $order, CartService $cart): RedirectResponse
EOF
IFS= read -r -d '' NEW8 <<'EOF' || true
    public function reorder(Request $request, Order $order, OrderService $orders): RedirectResponse
EOF
has app/Http/Controllers/OrderController.php "$OLD8"
IFS= read -r -d '' OLD9 <<'EOF' || true
        $added = 0;

        foreach ($order->items()->get() as $item) {
            if (! $item->product_variant_id) {
                continue;
            }

            try {
                $cart->add($item->product_variant_id, max(1, (int) $item->quantity));
                $added++;
            } catch (ValidationException) {
                // mahsulot tugagan yoki o'chirilgan: o'tkazib yuboramiz
            }
        }
EOF
IFS= read -r -d '' NEW9 <<'EOF' || true
        $added = $orders->reorder($order);
EOF
has app/Http/Controllers/OrderController.php "$OLD9"
IFS= read -r -d '' OLD10 <<'EOF' || true
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
EOF
IFS= read -r -d '' NEW10 <<'EOF' || true
    {
        $user = $request->user();

        $data = $request->validate([
            // Telegramda ochilgan hisobda eski parol yo'q.
            'current_password' => $user->has_password ? ['required', 'current_password'] : ['nullable'],
EOF
has app/Http/Controllers/ProfileController.php "$OLD10"
IFS= read -r -d '' OLD11 <<'EOF' || true
        $request->user()->update(['password' => $data['password']]);
EOF
IFS= read -r -d '' NEW11 <<'EOF' || true
        $user->forceFill(['password' => $data['password'], 'has_password' => true])->save();
EOF
has app/Http/Controllers/ProfileController.php "$OLD11"
IFS= read -r -d '' OLD12 <<'EOF' || true

    /** Kutilayotgan emailni shu foydalanuvchi sessiyasiga bog'lab eslab qoladi. */
EOF
IFS= read -r -d '' NEW12 <<'EOF' || true

    /** Mini App bu uchta metodni qayta yozadi (Tma\EmailController): qoida bitta, sahifalar boshqa. */
    protected function profileRoute(): string
    {
        return 'profile';
    }

    protected function verifyRoute(): string
    {
        return 'profile.email.verify';
    }

    protected function verifyView(): string
    {
        return 'pages.profile-email-verify';
    }

    /** Kutilayotgan emailni shu foydalanuvchi sessiyasiga bog'lab eslab qoladi. */
EOF
has app/Http/Controllers/ProfileEmailController.php "$OLD12"
IFS= read -r -d '' OLD13 <<'EOF' || true
        return redirect()->route('profile.email.verify')->with('status', "We sent a 6-digit code to {$email}.");
EOF
IFS= read -r -d '' NEW13 <<'EOF' || true
        return redirect()->route($this->verifyRoute())->with('status', "We sent a 6-digit code to {$email}.");
EOF
has app/Http/Controllers/ProfileEmailController.php "$OLD13"
IFS= read -r -d '' OLD14 <<'EOF' || true
        $email = $this->pendingEmail($request);

        if ($email === null) {
            return redirect()->route('profile');
        }

        return view('pages.profile-email-verify', ['email' => $email]);
EOF
IFS= read -r -d '' NEW14 <<'EOF' || true
        $email = $this->pendingEmail($request);

        if ($email === null) {
            return redirect()->route($this->profileRoute());
        }

        return view($this->verifyView(), ['email' => $email]);
EOF
has app/Http/Controllers/ProfileEmailController.php "$OLD14"
IFS= read -r -d '' OLD15 <<'EOF' || true
        $email = $this->pendingEmail($request);

        if ($email === null) {
            return redirect()->route('profile');
        }

        $digits = preg_replace('/\D+/', '', (string) $request->input('code')) ?? '';
EOF
IFS= read -r -d '' NEW15 <<'EOF' || true
        $email = $this->pendingEmail($request);

        if ($email === null) {
            return redirect()->route($this->profileRoute());
        }

        $digits = preg_replace('/\D+/', '', (string) $request->input('code')) ?? '';
EOF
has app/Http/Controllers/ProfileEmailController.php "$OLD15"
IFS= read -r -d '' OLD16 <<'EOF' || true
        return redirect()->intended(route('profile'))->with('status', 'Your email is verified.');
EOF
IFS= read -r -d '' NEW16 <<'EOF' || true
        return redirect()->route($this->profileRoute())->with('status', 'Your email is verified.');
EOF
has app/Http/Controllers/ProfileEmailController.php "$OLD16"
IFS= read -r -d '' OLD17 <<'EOF' || true
        return redirect()->route('profile')->withErrors([
EOF
IFS= read -r -d '' NEW17 <<'EOF' || true
        return redirect()->route($this->profileRoute())->withErrors([
EOF
has app/Http/Controllers/ProfileEmailController.php "$OLD17"
[ ! -e app/Http/Controllers/TelegramAccountController.php ] || fail "app/Http/Controllers/TelegramAccountController.php allaqachon mavjud"
same app/Http/Controllers/Tma/AuthController.php 3b7c08c15f12beb46682185eaa7e0b69b1f0c3edc40c54e67aeecfd6d03c1a15
[ ! -e app/Http/Controllers/Tma/EmailController.php ] || fail "app/Http/Controllers/Tma/EmailController.php allaqachon mavjud"
same app/Http/Controllers/Tma/OrderController.php b99a55ddbd64ff95914328a9ada21aad2d2c00798acfe97f8d00ffad7b3c2c01
IFS= read -r -d '' OLD18 <<'EOF' || true
            'locale' => ['sometimes', 'string', 'in:uz,ru,en'],
            'telegram_notifications' => ['sometimes', 'boolean'],
EOF
IFS= read -r -d '' NEW18 <<'EOF' || true
            'telegram_notifications' => ['nullable', 'boolean'],
            'locale' => ['required', Rule::in((array) config('telegram.locales'))],
EOF
has app/Http/Controllers/Tma/ProfileController.php "$OLD18"
IFS= read -r -d '' OLD19 <<'EOF' || true
        $user = $request->user();

        $user->forceFill([
            'locale' => $data['locale'] ?? $user->locale ?? 'uz',
            'telegram_notifications' => $data['telegram_notifications'] ?? false,
EOF
IFS= read -r -d '' NEW19 <<'EOF' || true
        $request->user()->forceFill([
            'telegram_notifications' => $request->boolean('telegram_notifications'),
            'locale' => $data['locale'],
EOF
has app/Http/Controllers/Tma/ProfileController.php "$OLD19"
IFS= read -r -d '' OLD20 <<'EOF' || true
        return redirect()->route('tma.profile')->with('status', 'Telegram settings updated.');
    }
    public function link(Request $request, TelegramLinkService $links, TelegramAuthService $telegram): RedirectResponse
EOF
IFS= read -r -d '' NEW20 <<'EOF' || true
        return redirect()->route('tma.profile')->with('status', 'Telegram settings saved.');
    }

    /** Telegramda ochilgan vaqtinchalik hisobni mavjud sayt hisobiga qo'shadi (email va parol bilan). */
    public function link(Request $request, TelegramLinkService $links, TelegramAuthService $telegram): RedirectResponse
EOF
has app/Http/Controllers/Tma/ProfileController.php "$OLD20"
[ ! -e app/Models/TelegramToken.php ] || fail "app/Models/TelegramToken.php allaqachon mavjud"
IFS= read -r -d '' OLD21 <<'EOF' || true

#[Fillable(['name', 'email', 'password', 'phone', 'address'])]
EOF
IFS= read -r -d '' NEW21 <<'EOF' || true

/** role va is_active ataylab $fillable da yo'q: oddiy forma orqali o'zgarmasin. */
#[Fillable(['name', 'email', 'password', 'phone', 'address'])]
EOF
has app/Models/User.php "$OLD21"
IFS= read -r -d '' OLD22 <<'EOF' || true
        'is_active' => true,
    ];
EOF
IFS= read -r -d '' NEW22 <<'EOF' || true
        'is_active' => true,
        'has_password' => true,
        'telegram_notifications' => true,
    ];
EOF
has app/Models/User.php "$OLD22"
IFS= read -r -d '' OLD23 <<'EOF' || true
            'has_password' => 'boolean',
        ];
EOF
IFS= read -r -d '' NEW23 <<'EOF' || true
            'has_password' => 'boolean',
            'telegram_notifications' => 'boolean',
        ];
EOF
has app/Models/User.php "$OLD23"
IFS= read -r -d '' OLD24 <<'EOF' || true

    public function isStaff(): bool
EOF
IFS= read -r -d '' NEW24 <<'EOF' || true

    /** Admin panelga kira oladigan xodimlar. */
    public function isStaff(): bool
EOF
has app/Models/User.php "$OLD24"
IFS= read -r -d '' OLD25 <<'EOF' || true

    public function avatarUrl(): ?string
EOF
IFS= read -r -d '' NEW25 <<'EOF' || true

    /** Faqat Telegram orqali kiriladigan hisob (email va Google/GitHub yo'q): sayt hisobiga qo'shsa bo'ladi. */
    public function isTelegramPlaceholder(): bool
    {
        return $this->email === null
            && $this->hasRole(UserRole::Customer)
            && ! $this->socialAccounts()->exists();
    }

    /** Profil rasmi URL i (yo'q bo'lsa null: sayt bosh harf, Filament standart avatar ko'rsatadi). */
    public function avatarUrl(): ?string
EOF
has app/Models/User.php "$OLD25"
IFS= read -r -d '' OLD26 <<'EOF' || true

    public function getFilamentAvatarUrl(): ?string
EOF
IFS= read -r -d '' NEW26 <<'EOF' || true

    /** Filament panellaridagi avatar (admin va partner). */
    public function getFilamentAvatarUrl(): ?string
EOF
has app/Models/User.php "$OLD26"
IFS= read -r -d '' OLD27 <<'EOF' || true

    public function socialAccounts(): HasMany
EOF
IFS= read -r -d '' NEW27 <<'EOF' || true

    /** Google / GitHub hisoblari (Telegram bu yerda emas: u users.telegram_id da). */
    public function socialAccounts(): HasMany
EOF
has app/Models/User.php "$OLD27"
IFS= read -r -d '' OLD28 <<'EOF' || true

    public function brands(): BelongsToMany
EOF
IFS= read -r -d '' NEW28 <<'EOF' || true

    /** Hamkor boshqaradigan brendlar. */
    public function brands(): BelongsToMany
EOF
has app/Models/User.php "$OLD28"
IFS= read -r -d '' OLD29 <<'EOF' || true
        $this->brandIdsCache ??= $this->brands()
            ->pluck('brands.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
EOF
IFS= read -r -d '' NEW29 <<'EOF' || true
        $this->brandIdsCache ??= $this->brands()->pluck('brands.id')->map(fn ($id): int => (int) $id)->all();
EOF
has app/Models/User.php "$OLD29"
IFS= read -r -d '' OLD30 <<'EOF' || true

    public function isTelegramPlaceholder(): bool
    {
        return $this->telegram_id !== null
            && ! $this->has_password
            && ($this->email === null || str_ends_with($this->email, '@telegram.invalid'));
    }
EOF
IFS= read -r -d '' NEW30 <<'EOF' || true
EOF
has app/Models/User.php "$OLD30"
[ ! -e app/Observers/TelegramOrderObserver.php ] || fail "app/Observers/TelegramOrderObserver.php allaqachon mavjud"
[ ! -e app/Observers/TelegramSupportObserver.php ] || fail "app/Observers/TelegramSupportObserver.php allaqachon mavjud"
IFS= read -r -d '' OLD31 <<'EOF' || true

        // Tunnel yoki reverse proxy orqasida havolalar https bo'lib chiqsin (config/telegram.php).
EOF
IFS= read -r -d '' NEW31 <<'EOF' || true

        // Telegram xabarnomalari (buyurtma holati, support javobi).
        \App\Models\Order::observe(\App\Observers\TelegramOrderObserver::class);
        \App\Models\SupportMessage::observe(\App\Observers\TelegramSupportObserver::class);

        // Tunnel yoki reverse proxy orqasida havolalar https bo'lib chiqsin (config/telegram.php).
EOF
has app/Providers/AppServiceProvider.php "$OLD31"
[ ! -e app/Services/AccountMerger.php ] || fail "app/Services/AccountMerger.php allaqachon mavjud"
IFS= read -r -d '' OLD32 <<'EOF' || true
            $user->forceFill(['email_verified_at' => now()])->save();
EOF
IFS= read -r -d '' NEW32 <<'EOF' || true
            $user->forceFill(['email_verified_at' => now(), 'has_password' => false])->save();
EOF
has app/Services/EmailSignInService.php "$OLD32"
IFS= read -r -d '' OLD33 <<'EOF' || true
use App\Models\User;
use App\Support\Money;
EOF
IFS= read -r -d '' NEW33 <<'EOF' || true
use App\Models\User;
use App\Support\DeliveryAddress;
use App\Support\Money;
EOF
has app/Services/OrderService.php "$OLD33"
IFS= read -r -d '' OLD34 <<'EOF' || true
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
EOF
IFS= read -r -d '' NEW34 <<'EOF' || true
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
EOF
has app/Services/OrderService.php "$OLD34"
IFS= read -r -d '' OLD35 <<'EOF' || true
    }
}
EOF
IFS= read -r -d '' NEW35 <<'EOF' || true
    }

    /** Eski buyurtmadagi mahsulotlarni yana savatga qo'shadi; qo'shilgan qatorlar soni qaytadi. */
    public function reorder(Order $order): int
    {
        $added = 0;

        foreach ($order->items()->get() as $item) {
            if (! $item->product_variant_id) {
                continue;
            }

            try {
                $this->cart->add($item->product_variant_id, max(1, (int) $item->quantity));
                $added++;
            } catch (ValidationException) {
                // mahsulot tugagan yoki o'chirilgan: o'tkazib yuboramiz
            }
        }

        return $added;
    }

    /**
     * Mijoz hali tayyorlanmagan buyurtmaning telefoni, manzili yoki izohini o'zgartiradi
     * (sayt, Mini App va bot uchun bitta joy).
     *
     * @param  array<string, mixed>  $input  phone, city, address, note (faqat berilganlari o'zgaradi)
     */
    public function updateDelivery(Order $order, array $input): Order
    {
        foreach (['city', 'address', 'phone'] as $key) {
            if (is_string($input[$key] ?? null)) {
                $input[$key] = Str::squish($input[$key]);
            }
        }

        $data = Validator::make($input, [
            'phone' => ['sometimes', 'required', 'string', 'min:7', 'max:32', 'regex:/^[0-9+()\-\s]+$/'],
            'city' => ['nullable', 'string', 'max:50', 'required_with:address'],
            'address' => ['nullable', 'string', 'max:150', 'required_with:city'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($order, $data): Order {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Pending) {
                throw ValidationException::withMessages(['order' => 'This order can no longer be changed.']);
            }

            $changes = Arr::only($data, ['phone', 'note']);
            $city = $data['city'] ?? null;
            $street = $data['address'] ?? null;

            // Manzil o'zgarmagan bo'lsa xaritadagi pin va tafsilotlar saqlanib qoladi.
            if (filled($city) && filled($street) && ($city !== $locked->delivery_city || $street !== $locked->delivery_street)) {
                if (config('geocoding.require_pin')) {
                    throw ValidationException::withMessages(['address' => 'To change the address, cancel this order and place it again.']);
                }

                $changes = array_fill_keys(Order::DELIVERY_FIELDS, null) + $changes;
                $changes['delivery_city'] = $city;
                $changes['delivery_street'] = $street;
                $changes['address'] = DeliveryAddress::format(['address' => $street, 'city' => $city]);
            }

            if ($changes !== []) {
                $locked->update($changes);
            }

            return $locked;
        });
    }
}
EOF
has app/Services/OrderService.php "$OLD35"
IFS= read -r -d '' OLD36 <<'EOF' || true
                $user->forceFill(['email_verified_at' => $email !== null ? now() : null])->save();
EOF
IFS= read -r -d '' NEW36 <<'EOF' || true
                $user->forceFill(['email_verified_at' => $email !== null ? now() : null, 'has_password' => false])->save();
EOF
has app/Services/SocialAuthService.php "$OLD36"
[ ! -e app/Services/Telegram/BotApi.php ] || fail "app/Services/Telegram/BotApi.php allaqachon mavjud"
[ ! -e app/Services/Telegram/TelegramNotifier.php ] || fail "app/Services/Telegram/TelegramNotifier.php allaqachon mavjud"
[ ! -e app/Services/Telegram/TelegramUrls.php ] || fail "app/Services/Telegram/TelegramUrls.php allaqachon mavjud"
IFS= read -r -d '' OLD37 <<'EOF' || true
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
EOF
IFS= read -r -d '' NEW37 <<'EOF' || true
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
EOF
has app/Services/TelegramAuthService.php "$OLD37"
IFS= read -r -d '' OLD38 <<'EOF' || true

    /** @param  array<string, mixed>  $telegram */
EOF
IFS= read -r -d '' NEW38 <<'EOF' || true

    /**
     * Parolsiz kirish (Mini App yoki botdagi bir martalik havola). Mehmon savati, sevimlilari va
     * support suhbati hisobga qo'shiladi. true qaytsa sessiyada boshqa foydalanuvchi bor edi.
     */
    public function login(Request $request, User $user): bool
    {
        if ($request->user()?->is($user)) {
            return false;
        }

        $switched = Auth::check();

        // Boshqa hisob ochiq qolgan bo'lsa, uning sessiyasi yangi foydalanuvchiga o'tmasin.
        if ($switched) {
            Auth::logout();
            $request->session()->invalidate();
        }

        app(WebSignIn::class)->login($request, $user);

        return $switched;
    }

    /** @param  array<string, mixed>  $telegram */
EOF
has app/Services/TelegramAuthService.php "$OLD38"
IFS= read -r -d '' OLD39 <<'EOF' || true

        try {
            $user->forceFill(['telegram_id' => $telegram['id']])->save();
EOF
IFS= read -r -d '' NEW39 <<'EOF' || true

        $language = substr((string) ($telegram['language_code'] ?? ''), 0, 2);

        try {
            $user->forceFill([
                'telegram_id' => $telegram['id'],
                'has_password' => false,
                'locale' => in_array($language, (array) config('telegram.locales'), true) ? $language : null,
            ])->save();
EOF
has app/Services/TelegramAuthService.php "$OLD39"
same app/Services/TelegramLinkService.php f3f7c1ebf43e9c84f0ade7f0c7efbafb5fb274870747bb9beaafaa946abc464f
[ ! -e app/Support/DeliveryAddress.php ] || fail "app/Support/DeliveryAddress.php allaqachon mavjud"
IFS= read -r -d '' OLD40 <<'EOF' || true
    /* Mini App ning ochiq HTTPS manzili. Bo'sh bo'lsa APP_URL + /tma. */
    'webapp_url' => env('TELEGRAM_WEBAPP_URL'),

EOF
IFS= read -r -d '' NEW40 <<'EOF' || true
    /* Mini App ning ochiq HTTPS manzili. Bo'sh bo'lsa sayt manzili + /tma. */
    'webapp_url' => env('TELEGRAM_WEBAPP_URL'),

    /* Saytning ochiq manzili (botdagi kirish havolalari). Bo'sh bo'lsa webapp_url dan olinadi. */
    'public_url' => env('TELEGRAM_PUBLIC_URL'),

    /* Bot tillari va standart til. */
    'locales' => ['uz', 'ru', 'en'],
    'default_locale' => env('TELEGRAM_DEFAULT_LOCALE', 'uz'),

EOF
has config/telegram.php "$OLD40"
IFS= read -r -d '' OLD41 <<'EOF' || true
    /* Saytdagi "Telegram bilan kirish" tugmasi uchun bot username (@ siz). Bo'sh bo'lsa tugma ko'rinmaydi. */
EOF
IFS= read -r -d '' NEW41 <<'EOF' || true
    /* Bot username (@ siz): saytdagi "Telegram bilan kirish" tugmasi va ulash havolasi uchun. */
EOF
has config/telegram.php "$OLD41"
same database/migrations/2026_11_27_180000_add_has_password_to_users_table.php cae5fb7d6572dfbfbeccc141b93df787075a89687eba0e9b9337f5136a8cc476
same database/migrations/2026_11_27_181000_add_telegram_notifications_to_users_table.php b3079554012c1ab3ac6fa28be64508e7969cf016d214326ae2519c7248ea9a4a
[ ! -e database/migrations/2026_12_05_100000_add_telegram_account_fields.php ] || fail "database/migrations/2026_12_05_100000_add_telegram_account_fields.php allaqachon mavjud"
[ ! -e lang/en/notify.php ] || fail "lang/en/notify.php allaqachon mavjud"
[ ! -e lang/ru/notify.php ] || fail "lang/ru/notify.php allaqachon mavjud"
[ ! -e lang/uz/notify.php ] || fail "lang/uz/notify.php allaqachon mavjud"
IFS= read -r -d '' OLD42 <<'EOF' || true
        <env name="NIGHTWATCH_ENABLED" value="false"/>
    </php>
EOF
IFS= read -r -d '' NEW42 <<'EOF' || true
        <env name="NIGHTWATCH_ENABLED" value="false"/>
        <!-- Testlar haqiqiy botga xabar yubormasin. -->
        <env name="TELEGRAM_BOT_TOKEN" value="" force="true"/>
        <env name="TELEGRAM_BOT_USERNAME" value="" force="true"/>
        <env name="TELEGRAM_WEBAPP_URL" value="" force="true"/>
        <env name="TELEGRAM_PUBLIC_URL" value="" force="true"/>
        <env name="TELEGRAM_DEFAULT_LOCALE" value="uz" force="true"/>
        <env name="GEOCODING_DRIVER" value="nominatim"/>
    </php>
EOF
has phpunit.xml "$OLD42"
IFS= read -r -d '' OLD43 <<'EOF' || true
        @endif
    </aside>
EOF
IFS= read -r -d '' NEW43 <<'EOF' || true
        @endif

        @if ($order->isCancellableByCustomer())
            <details class="border-t border-border-glass pt-4" @if ($errors->hasAny(['order', 'phone', 'city', 'address', 'note'])) open @endif>
                <summary class="cursor-pointer text-xs font-mono font-bold uppercase tracking-wider text-primary">Edit delivery details</summary>
                <form method="POST" action="{{ route('orders.update', $order) }}" class="mt-4 space-y-3">
                    @csrf
                    @method('PUT')
                    @error('order')
                        <p class="text-xs text-red-400" role="alert">{{ $message }}</p>
                    @enderror
                    <x-field name="phone" label="Phone" type="tel" :value="$order->phone" required />
                    <x-field name="city" label="City" :value="$order->delivery_city" />
                    <x-field name="address" label="Street address" :value="$order->delivery_street" />
                    <x-field name="note" label="Note for the courier" :value="$order->note" />
                    <button type="submit" class="water-ripple-target rounded-full bg-primary px-5 py-2 font-display text-xs font-bold uppercase tracking-wider text-black">Save</button>
                </form>
            </details>
        @endif
    </aside>
EOF
has resources/views/pages/order.blade.php "$OLD43"
IFS= read -r -d '' OLD44 <<'EOF' || true
            <h2 class="font-display font-bold text-xl text-text-crisp mb-5">Change password</h2>
EOF
IFS= read -r -d '' NEW44 <<'EOF' || true
            <h2 class="font-display font-bold text-xl text-text-crisp mb-5">{{ $user->has_password ? 'Change password' : 'Set a password' }}</h2>
EOF
has resources/views/pages/profile.blade.php "$OLD44"
IFS= read -r -d '' OLD45 <<'EOF' || true
                <x-field name="current_password" label="Current password" type="password" autocomplete="current-password" required />
EOF
IFS= read -r -d '' NEW45 <<'EOF' || true
                @if ($user->has_password)
                    <x-field name="current_password" label="Current password" type="password" autocomplete="current-password" required />
                @endif
EOF
has resources/views/pages/profile.blade.php "$OLD45"
IFS= read -r -d '' OLD46 <<'EOF' || true
        </div>
    </section>

    {{-- MAVZU --}}
EOF
IFS= read -r -d '' NEW46 <<'EOF' || true
        </div>
    </section>

    @auth
        @include('partials.settings-telegram', ['user' => $user])
    @endauth

    {{-- MAVZU --}}
EOF
has resources/views/pages/settings.blade.php "$OLD46"
[ ! -e resources/views/partials/settings-telegram.blade.php ] || fail "resources/views/partials/settings-telegram.blade.php allaqachon mavjud"
[ ! -e resources/views/telegram/login.blade.php ] || fail "resources/views/telegram/login.blade.php allaqachon mavjud"
[ ! -e resources/views/tma/email-verify.blade.php ] || fail "resources/views/tma/email-verify.blade.php allaqachon mavjud"
IFS= read -r -d '' OLD47 <<'EOF' || true
        <form method="POST" action="{{ route('tma.orders.update', $order) }}" data-once>
EOF
IFS= read -r -d '' NEW47 <<'EOF' || true
        <form method="POST" action="{{ route('orders.update', $order) }}" data-once>
EOF
has resources/views/tma/order.blade.php "$OLD47"
IFS= read -r -d '' OLD48 <<'EOF' || true
    <form method="POST" action="{{ route('tma.orders.cancel', $order) }}" data-confirm="Cancel this order?">
EOF
IFS= read -r -d '' NEW48 <<'EOF' || true
    <form method="POST" action="{{ route('orders.cancel', $order) }}" data-confirm="Cancel this order?">
EOF
has resources/views/tma/order.blade.php "$OLD48"
IFS= read -r -d '' OLD49 <<'EOF' || true
    <label class="field"><span>Email{{ $user->email === null ? ' (optional)' : '' }}</span>
        <input type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255" @required($user->email !== null)>
    </label>
EOF
IFS= read -r -d '' NEW49 <<'EOF' || true
EOF
has resources/views/tma/profile.blade.php "$OLD49"
IFS= read -r -d '' OLD50 <<'EOF' || true

@if ($placeholder)
EOF
IFS= read -r -d '' NEW50 <<'EOF' || true

<h2>Email</h2>
<form method="POST" action="{{ route('tma.profile.email.store') }}" class="panel" data-once>
    @csrf
    <p class="muted small">
        @if ($user->email)
            {{ $user->email }} &middot; {{ $user->email_verified_at ? 'verified' : 'not verified' }}
        @else
            No email added yet.
        @endif
    </p>
    <label class="field"><span>{{ $user->email ? 'New or current email' : 'Email' }}</span>
        <input type="email" name="email" value="{{ old('email', $user->email_verified_at ? '' : $user->email) }}" maxlength="255" autocomplete="email" required>
    </label>
    <button type="submit" class="btn btn-small">Send code</button>
</form>

@if ($placeholder)
EOF
has resources/views/tma/profile.blade.php "$OLD50"
IFS= read -r -d '' OLD51 <<'EOF' || true
            <input type="email" name="email" value="{{ old('email') }}" maxlength="255" autocomplete="username" required>
EOF
IFS= read -r -d '' NEW51 <<'EOF' || true
            <input type="email" name="email" value="{{ $errors->has('link') ? old('email') : '' }}" maxlength="255" autocomplete="username" required>
EOF
has resources/views/tma/profile.blade.php "$OLD51"
[ ! -e routes/telegram.php ] || fail "routes/telegram.php allaqachon mavjud"
IFS= read -r -d '' OLD52 <<'EOF' || true
use App\Http\Controllers\Tma\CheckoutController;
use App\Http\Controllers\Tma\FavoriteController;
EOF
IFS= read -r -d '' NEW52 <<'EOF' || true
use App\Http\Controllers\Tma\CheckoutController;
use App\Http\Controllers\Tma\EmailController;
use App\Http\Controllers\Tma\FavoriteController;
EOF
has routes/tma.php "$OLD52"
IFS= read -r -d '' OLD53 <<'EOF' || true
        Route::put('orders/{order}', [OrderController::class, 'update'])->name('orders.update');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

        Route::put('orders/{order}', [OrderController::class, 'update'])->name('orders.update');
EOF
IFS= read -r -d '' NEW53 <<'EOF' || true
EOF
has routes/tma.php "$OLD53"
IFS= read -r -d '' OLD54 <<'EOF' || true
        Route::get('profile', [ProfileController::class, 'show'])->name('profile');
        Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:10,1,tma-avatar')->name('profile.avatar.update');
EOF
IFS= read -r -d '' NEW54 <<'EOF' || true
        Route::get('profile', [ProfileController::class, 'show'])->name('profile');
        Route::post('profile/email', [EmailController::class, 'store'])->middleware('throttle:6,1,profile-email-send')->name('profile.email.store');
        Route::get('profile/email/verify', [EmailController::class, 'verifyForm'])->name('profile.email.verify');
        Route::post('profile/email/verify', [EmailController::class, 'verify'])->middleware('throttle:10,1,profile-email-verify')->name('profile.email.confirm');
        Route::post('profile/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:10,1,tma-avatar')->name('profile.avatar.update');
EOF
has routes/tma.php "$OLD54"
IFS= read -r -d '' OLD55 <<'EOF' || true
    Route::put("/orders/{order}", [\App\Http\Controllers\Tma\OrderController::class, "update"])->name("orders.update");
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
EOF
IFS= read -r -d '' NEW55 <<'EOF' || true
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::put('/orders/{order}', [OrderController::class, 'update'])->name('orders.update');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
EOF
has routes/web.php "$OLD55"
IFS= read -r -d '' OLD56 <<'EOF' || true

require __DIR__.'/support.php';
EOF
IFS= read -r -d '' NEW56 <<'EOF' || true

require __DIR__.'/telegram.php';

require __DIR__.'/support.php';
EOF
has routes/web.php "$OLD56"
[ ! -e tests/Feature/TelegramAccountTest.php ] || fail "tests/Feature/TelegramAccountTest.php allaqachon mavjud"
IFS= read -r -d '' OLD57 <<'EOF' || true
use App\Enums\OrderStatus;
use App\Models\Comment;
EOF
IFS= read -r -d '' NEW57 <<'EOF' || true
use App\Enums\OrderStatus;
use App\Mail\LoginCodeMail;
use App\Models\Comment;
EOF
has tests/Feature/TelegramMiniAppTest.php "$OLD57"
IFS= read -r -d '' OLD58 <<'EOF' || true
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
EOF
IFS= read -r -d '' NEW58 <<'EOF' || true
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
EOF
has tests/Feature/TelegramMiniAppTest.php "$OLD58"
IFS= read -r -d '' OLD59 <<'EOF' || true
    }
}
EOF
IFS= read -r -d '' NEW59 <<'EOF' || true
    }

    public function test_email_is_added_with_a_code_inside_the_mini_app(): void
    {
        Mail::fake();
        $this->user->forceFill(['email' => null, 'email_verified_at' => null])->save();
        $this->actingAs($this->user);

        $this->post('/tma/profile/email', ['email' => 'mini@example.test'])->assertRedirect(route('tma.profile.email.verify'));
        $this->assertNull($this->user->refresh()->email);

        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->get('/tma/profile/email/verify')->assertOk()->assertSee('mini@example.test');
        $this->post('/tma/profile/email/verify', ['code' => $code])->assertRedirect(route('tma.profile'));
        $this->assertSame('mini@example.test', $this->user->refresh()->email);
    }
}
EOF
has tests/Feature/TelegramMiniAppTest.php "$OLD59"

swap .env.example "$OLD1" "$NEW1"
swap app/Http/Controllers/CheckoutController.php "$OLD2" "$NEW2"
swap app/Http/Controllers/CheckoutController.php "$OLD3" "$NEW3"
swap app/Http/Controllers/CheckoutController.php "$OLD4" "$NEW4"
swap app/Http/Controllers/OrderController.php "$OLD5" "$NEW5"
swap app/Http/Controllers/OrderController.php "$OLD6" "$NEW6"
swap app/Http/Controllers/OrderController.php "$OLD7" "$NEW7"
swap app/Http/Controllers/OrderController.php "$OLD8" "$NEW8"
swap app/Http/Controllers/OrderController.php "$OLD9" "$NEW9"
swap app/Http/Controllers/ProfileController.php "$OLD10" "$NEW10"
swap app/Http/Controllers/ProfileController.php "$OLD11" "$NEW11"
swap app/Http/Controllers/ProfileEmailController.php "$OLD12" "$NEW12"
swap app/Http/Controllers/ProfileEmailController.php "$OLD13" "$NEW13"
swap app/Http/Controllers/ProfileEmailController.php "$OLD14" "$NEW14"
swap app/Http/Controllers/ProfileEmailController.php "$OLD15" "$NEW15"
swap app/Http/Controllers/ProfileEmailController.php "$OLD16" "$NEW16"
swap app/Http/Controllers/ProfileEmailController.php "$OLD17" "$NEW17"
mkdir -p app/Http/Controllers
cat > app/Http/Controllers/TelegramAccountController.php <<'EOF'
<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramUrls;
use App\Services\TelegramAuthService;
use App\Services\TelegramLinkService;
use App\Support\PasswordlessGuard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TelegramAccountController extends Controller
{
    /** Sozlamalar: botga ulanish havolasini beradi. */
    public function connect(Request $request, TelegramLinkService $links, TelegramUrls $urls, BotApi $api): RedirectResponse
    {
        if (! $request->user()->hasRole(UserRole::Customer)) {
            return back()->withErrors(['telegram' => 'Staff and partner accounts cannot be connected to Telegram.']);
        }

        $username = $api->configured() ? $urls->botUsername() : null;

        if ($username === null) {
            return back()->withErrors(['telegram' => 'The Telegram bot is not configured yet.']);
        }

        $token = $links->issue($request->user(), TelegramLinkService::LINK);

        return redirect()->to(route('settings').'#telegram')
            ->with('telegram_link', "https://t.me/{$username}?start=link_{$token}")
            ->with('telegram_command', "/start link_{$token}");
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'telegram_notifications' => ['nullable', 'boolean'],
            'locale' => ['required', Rule::in((array) config('telegram.locales'))],
        ]);

        $request->user()->forceFill([
            'telegram_notifications' => $request->boolean('telegram_notifications'),
            'locale' => $data['locale'],
        ])->save();

        return redirect()->to(route('settings').'#telegram')->with('status', 'Telegram settings saved.');
    }

    public function disconnect(Request $request, TelegramLinkService $links): RedirectResponse
    {
        $links->disconnect($request->user());

        return redirect()->to(route('settings').'#telegram')->with('status', 'Telegram disconnected.');
    }

    /** GET tokenni ishlatmaydi: Telegram havolani oldindan ochib ko'rishi mumkin. */
    public function showLogin(string $token, TelegramLinkService $links): View
    {
        return view('telegram.login', [
            'token' => $token,
            'account' => $links->peek($token, TelegramLinkService::LOGIN),
        ]);
    }

    public function login(Request $request, string $token, TelegramLinkService $links, TelegramAuthService $telegram): RedirectResponse
    {
        $user = $links->consume($token, TelegramLinkService::LOGIN);

        if (! $user) {
            return redirect()->route('telegram.login', $token);
        }

        PasswordlessGuard::ensureAllowed($user);
        $telegram->login($request, $user);

        return redirect()->route('profile')->with('status', 'Signed in with Telegram.');
    }
}
EOF

cat > app/Http/Controllers/Tma/AuthController.php <<'EOF'
<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Services\TelegramAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function store(Request $request, TelegramAuthService $telegram): JsonResponse
    {
        $data = $request->validate(['init_data' => ['required', 'string', 'max:8192']]);

        $user = $telegram->userFor($telegram->verify($data['init_data']));

        $intended = $request->session()->pull('tma.intended');

        if ($telegram->login($request, $user)) {
            $intended = null;
        }

        return response()->json(['redirect' => $intended ?? route('tma.home')]);
    }
}
EOF

mkdir -p app/Http/Controllers/Tma
cat > app/Http/Controllers/Tma/EmailController.php <<'EOF'
<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\ProfileEmailController;

/** Mini App ichida email qo'shish va kod bilan tasdiqlash (qoidalar saytdagidek). */
class EmailController extends ProfileEmailController
{
    protected function profileRoute(): string
    {
        return 'tma.profile';
    }

    protected function verifyRoute(): string
    {
        return 'tma.profile.email.verify';
    }

    protected function verifyView(): string
    {
        return 'tma.email-verify';
    }
}
EOF

cat > app/Http/Controllers/Tma/OrderController.php <<'EOF'
<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        return view('tma.orders', [
            'orders' => $request->user()->orders()->withCount('items')->latest('id')->paginate(10),
        ]);
    }

    public function show(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        return view('tma.order', ['order' => $order->load('items')]);
    }

    public function reorder(Request $request, Order $order, OrderService $orders): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        $added = $orders->reorder($order);

        return redirect()->route('tma.cart')->with('status', $added > 0
            ? "{$added} item(s) added to your cart."
            : 'None of these items are available right now.');
    }
}
EOF

swap app/Http/Controllers/Tma/ProfileController.php "$OLD18" "$NEW18"
swap app/Http/Controllers/Tma/ProfileController.php "$OLD19" "$NEW19"
swap app/Http/Controllers/Tma/ProfileController.php "$OLD20" "$NEW20"
mkdir -p app/Models
cat > app/Models/TelegramToken.php <<'EOF'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bir martalik token: "link" (saytdan botga) yoki "login" (botdan saytga). Bazada faqat xeshi turadi. */
class TelegramToken extends Model
{
    protected $fillable = ['user_id', 'purpose', 'token_hash', 'expires_at', 'used_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
EOF

swap app/Models/User.php "$OLD21" "$NEW21"
swap app/Models/User.php "$OLD22" "$NEW22"
swap app/Models/User.php "$OLD23" "$NEW23"
swap app/Models/User.php "$OLD24" "$NEW24"
swap app/Models/User.php "$OLD25" "$NEW25"
swap app/Models/User.php "$OLD26" "$NEW26"
swap app/Models/User.php "$OLD27" "$NEW27"
swap app/Models/User.php "$OLD28" "$NEW28"
swap app/Models/User.php "$OLD29" "$NEW29"
swap app/Models/User.php "$OLD30" "$NEW30"
mkdir -p app/Observers
cat > app/Observers/TelegramOrderObserver.php <<'EOF'
<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Buyurtma qayerdan yaratilsa yoki o'zgarsa ham (sayt, bot, Mini App, admin) mijozga xabar boradi. */
class TelegramOrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private TelegramNotifier $notifier) {}

    public function created(Order $order): void
    {
        $this->quietly(fn () => $this->notifier->orderPlaced($order->load(['items', 'user'])));
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $this->quietly(fn () => $this->notifier->orderStatusChanged($order->load('user')));
        }
    }

    /** Xabar yuborilmasa ham buyurtma jarayoni to'xtamaydi. */
    private function quietly(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::warning('Telegram order notification failed: '.$e::class);
        }
    }
}
EOF

mkdir -p app/Observers
cat > app/Observers/TelegramSupportObserver.php <<'EOF'
<?php

namespace App\Observers;

use App\Enums\SenderType;
use App\Models\SupportMessage;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramSupportObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private TelegramNotifier $notifier) {}

    public function created(SupportMessage $message): void
    {
        if ($message->sender_type === SenderType::Customer) {
            return;
        }

        try {
            $this->notifier->supportReply($message);
        } catch (Throwable $e) {
            Log::warning('Telegram support notification failed: '.$e::class);
        }
    }
}
EOF

swap app/Providers/AppServiceProvider.php "$OLD31" "$NEW31"
mkdir -p app/Services
cat > app/Services/AccountMerger.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\SenderType;
use App\Models\Cart;
use App\Models\Comment;
use App\Models\Order;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Telegramda avtomatik yaratilgan hisobni foydalanuvchining sayt hisobiga qo'shadi:
 * savat, sevimlilar, buyurtmalar, izohlar va support suhbatlari yo'qolmaydi.
 */
class AccountMerger
{
    public function __construct(private CommentService $comments, private SupportChatService $support) {}

    public function merge(User $from, User $into): void
    {
        // Haqiqiy (email bilan ochilgan) hisob hech qachon o'chirilmaydi.
        if ($from->is($into) || ! $from->isTelegramPlaceholder()) {
            throw new InvalidArgumentException('Only a Telegram placeholder account can be merged.');
        }

        DB::transaction(function () use ($from, $into): void {
            $this->carts($from, $into);
            $this->wishlist($from, $into);
            Order::query()->where('user_id', $from->id)->update(['user_id' => $into->id]);
            $this->comments($from, $into);
            $this->supportChats($from, $into);
            $this->profile($from, $into);
            DB::table('audit_logs')->where('actor_id', $from->id)->update(['actor_id' => $into->id]);

            $from->delete();
        });
    }

    private function carts(User $from, User $into): void
    {
        $old = Cart::query()->where('user_id', $from->id)->with('items')->get();
        if ($old->isEmpty()) {
            return;
        }

        $mine = Cart::query()->firstOrCreate(['user_id' => $into->id]);

        foreach ($old as $cart) {
            foreach ($cart->items as $item) {
                $existing = $mine->items()->where('product_variant_id', $item->product_variant_id)->first();
                $qty = min(CartService::MAX_QTY, (int) $item->quantity + ($existing ? (int) $existing->quantity : 0));
                $mine->items()->updateOrCreate(['product_variant_id' => $item->product_variant_id], ['quantity' => $qty]);
            }
            $cart->delete();
        }
    }

    private function wishlist(User $from, User $into): void
    {
        foreach (WishlistItem::query()->where('user_id', $from->id)->orderBy('id')->get() as $item) {
            WishlistItem::query()->firstOrCreate(['user_id' => $into->id, 'product_id' => $item->product_id]);
            $item->delete();
        }
    }

    private function comments(User $from, User $into): void
    {
        $moved = Comment::query()->where('user_id', $from->id)->with('commentable')->get();

        foreach ($moved as $comment) {
            // Bitta mahsulotga ikkita baho bo'lmaydi: sayt hisobidagisi qoladi.
            if ($comment->rating !== null && $comment->commentable && $this->comments->hasRated($into, $comment->commentable)) {
                $comment->forceFill(['rating' => null]);
            }
            $comment->forceFill(['user_id' => $into->id])->save();
        }

        $moved->pluck('commentable')->filter()
            ->unique(fn ($item) => $item->getMorphClass().':'.$item->getKey())
            ->each(fn ($item) => $this->comments->refresh($item));
    }

    private function supportChats(User $from, User $into): void
    {
        SupportMessage::query()
            ->where('sender_type', SenderType::Customer->value)
            ->where('sender_id', $from->id)
            ->update(['sender_id' => $into->id]);

        $mine = $this->support->findOpen($into, null);
        $theirs = $this->support->findOpen($from, null);

        if ($mine && $theirs) {
            SupportMessage::query()->where('conversation_id', $theirs->id)->update(['conversation_id' => $mine->id]);
            $mine->forceFill(['last_message_at' => now()])->save();
            $theirs->delete();
        }

        SupportConversation::query()->where('user_id', $from->id)->update(['user_id' => $into->id]);
    }

    /** Sayt hisobida bo'sh bo'lgan maydonlar Telegram hisobidan to'ldiriladi. */
    private function profile(User $from, User $into): void
    {
        $fill = [];
        foreach (['phone', 'address', 'locale'] as $field) {
            if (blank($into->{$field}) && filled($from->{$field})) {
                $fill[$field] = $from->{$field};
            }
        }

        if (filled($from->avatar_path)) {
            if (blank($into->avatar_path)) {
                $fill['avatar_path'] = $from->avatar_path;
            } else {
                Storage::disk(AvatarService::DISK)->delete($from->avatar_path);
            }
        }

        // telegram_id unique: avval eski hisobdan bo'shatiladi.
        $from->forceFill(['telegram_id' => null, 'telegram_username' => null, 'avatar_path' => null])->save();

        if ($fill !== []) {
            $into->forceFill($fill)->save();
        }
    }
}
EOF

swap app/Services/EmailSignInService.php "$OLD32" "$NEW32"
swap app/Services/OrderService.php "$OLD33" "$NEW33"
swap app/Services/OrderService.php "$OLD34" "$NEW34"
swap app/Services/OrderService.php "$OLD35" "$NEW35"
swap app/Services/SocialAuthService.php "$OLD36" "$NEW36"
mkdir -p app/Services/Telegram
cat > app/Services/Telegram/BotApi.php <<'EOF'
<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Telegram Bot API mijozi. Xatolik tashlamaydi: javob har doim ['ok' => bool, ...] ko'rinishida.
 * Token URL ichida bo'lgani uchun URL hech qachon logga yozilmaydi.
 */
class BotApi
{
    private const BASE = 'https://api.telegram.org';

    public function configured(): bool
    {
        return $this->token() !== '';
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function call(string $method, array $params = [], int $timeout = 10): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'description' => 'TELEGRAM_BOT_TOKEN is not set.'];
        }

        try {
            $response = Http::connectTimeout(5)->timeout($timeout)->post($this->url($method), $params);
        } catch (ConnectionException) {
            Log::warning("Telegram {$method}: connection failed.");

            return ['ok' => false, 'description' => 'connection failed'];
        }

        return $this->result($method, $response->json(), $response->status());
    }

    /** @param  array<string, mixed>  $markup */
    public function sendMessage(int|string $chatId, string $text, array $markup = []): array
    {
        return $this->call('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ] + ($markup === [] ? [] : ['reply_markup' => $markup]));
    }

    /** @param  array<string, mixed>  $markup */
    public function editMessageText(int|string $chatId, int $messageId, string $text, array $markup = []): array
    {
        return $this->call('editMessageText', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true],
        ] + ($markup === [] ? [] : ['reply_markup' => $markup]));
    }

    public function answerCallback(string $callbackId, ?string $text = null, bool $alert = false): array
    {
        return $this->call('answerCallbackQuery', array_filter([
            'callback_query_id' => $callbackId,
            'text' => $text,
            'show_alert' => $alert,
        ], fn ($value) => $value !== null && $value !== false));
    }

    /**
     * Rasm fayl sifatida yuklanadi: lokal (localhost) manzildagi rasmni Telegram o'zi ocholmaydi.
     *
     * @param  array<string, mixed>  $markup
     */
    public function sendPhoto(int|string $chatId, string $contents, string $filename, string $caption, array $markup = []): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'description' => 'TELEGRAM_BOT_TOKEN is not set.'];
        }

        $fields = ['chat_id' => (string) $chatId, 'caption' => $caption, 'parse_mode' => 'HTML'];
        if ($markup !== []) {
            $fields['reply_markup'] = json_encode($markup, JSON_UNESCAPED_UNICODE);
        }

        try {
            $response = Http::connectTimeout(5)->timeout(20)
                ->attach('photo', $contents, $filename)
                ->post($this->url('sendPhoto'), $fields);
        } catch (ConnectionException) {
            Log::warning('Telegram sendPhoto: connection failed.');

            return ['ok' => false, 'description' => 'connection failed'];
        }

        return $this->result('sendPhoto', $response->json(), $response->status());
    }

    /** Foydalanuvchi yuborgan faylni yuklab oladi (profil rasmi uchun). */
    public function downloadFile(string $fileId, int $maxBytes): ?string
    {
        $file = $this->call('getFile', ['file_id' => $fileId]);
        $path = $file['result']['file_path'] ?? null;

        if (! ($file['ok'] ?? false) || ! is_string($path) || (int) ($file['result']['file_size'] ?? 0) > $maxBytes) {
            return null;
        }

        try {
            $response = Http::connectTimeout(5)->timeout(20)->get(self::BASE.'/file/bot'.$this->token().'/'.$path);
        } catch (ConnectionException) {
            Log::warning('Telegram file download: connection failed.');

            return null;
        }

        $body = $response->successful() ? $response->body() : '';

        return $body !== '' && strlen($body) <= $maxBytes ? $body : null;
    }

    private function token(): string
    {
        return (string) config('telegram.bot_token');
    }

    private function url(string $method): string
    {
        return self::BASE.'/bot'.$this->token().'/'.$method;
    }

    /** @return array<string, mixed> */
    private function result(string $method, mixed $json, int $status): array
    {
        $json = is_array($json) ? $json : ['ok' => false, 'description' => 'invalid response'];

        if (($json['ok'] ?? false) !== true) {
            $description = (string) ($json['description'] ?? 'unknown error');
            // "message is not modified" zararsiz: tugma ikki marta bosilganda keladi.
            if (! str_contains($description, 'message is not modified')) {
                Log::warning("Telegram {$method} failed.", ['status' => $status, 'description' => $description]);
            }
        }

        return $json;
    }
}
EOF

mkdir -p app/Services/Telegram
cat > app/Services/Telegram/TelegramNotifier.php <<'EOF'
<?php

namespace App\Services\Telegram;

use App\Models\Order;
use App\Models\SupportMessage;
use App\Models\User;

/** Foydalanuvchiga botdan xabar: buyurtma qabul qilindi, holati o'zgardi, operator javob berdi. */
class TelegramNotifier
{
    public function __construct(private BotApi $api, private TelegramUrls $urls) {}

    public function orderPlaced(Order $order): void
    {
        $user = $order->user;
        if (! $user || ! $user->telegram_notifications) {
            return;
        }

        $locale = $this->locale($user);
        $lines = $order->items
            ->map(fn ($item): string => '• '.e($item->product_name).' ('.e((string) $item->variant_name).') × '.(int) $item->quantity)
            ->implode("\n");

        $this->send($user, __('notify.order_placed', [
            'number' => $order->number,
            'items' => $lines,
            'total' => $order->total_price,
            'address' => e((string) $order->address),
        ], $locale), $this->orderButtons($order, $locale));
    }

    public function orderStatusChanged(Order $order): void
    {
        $user = $order->user;
        if (! $user || ! $user->telegram_notifications) {
            return;
        }

        $locale = $this->locale($user);

        $this->send($user, __('notify.status.'.$order->status->value, [
            'number' => $order->number,
            'total' => $order->total_price,
        ], $locale), $this->orderButtons($order, $locale));
    }

    /** Operator javobi xabarnomalar o'chiq bo'lsa ham yuboriladi: bu foydalanuvchining o'z savoliga javob. */
    public function supportReply(SupportMessage $message): void
    {
        $user = $message->conversation?->user;
        if (! $user) {
            return;
        }

        $locale = $this->locale($user);

        $this->send($user, __('notify.support', ['body' => e($message->body)], $locale), [
            'inline_keyboard' => [[['text' => __('notify.reply', [], $locale), 'callback_data' => 'support']]],
        ]);
    }

    public function accountLinked(User $user): void
    {
        $this->send($user, __('notify.linked', ['name' => e($user->name)], $this->locale($user)));
    }

    /** @param  array<string, mixed>  $markup */
    public function send(User $user, string $text, array $markup = []): void
    {
        if ($user->telegram_id === null || ! $this->api->configured()) {
            return;
        }

        $this->api->sendMessage($user->telegram_id, $text, $markup);
    }

    public function locale(User $user): string
    {
        return in_array($user->locale, (array) config('telegram.locales'), true)
            ? $user->locale
            : (string) config('telegram.default_locale');
    }

    /** @return array<string, mixed> */
    private function orderButtons(Order $order, string $locale): array
    {
        $row = [['text' => __('notify.view_order', [], $locale), 'callback_data' => 'o:'.$order->id]];

        $url = $this->urls->app('orders/'.$order->id);
        if ($this->urls->isPublic($url)) {
            $row[] = ['text' => __('notify.open_app', [], $locale), 'web_app' => ['url' => $url]];
        }

        return ['inline_keyboard' => [$row]];
    }
}
EOF

mkdir -p app/Services/Telegram
cat > app/Services/Telegram/TelegramUrls.php <<'EOF'
<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Cache;

/** Bot, Mini App va saytning tashqi manzillari. */
class TelegramUrls
{
    public function __construct(private BotApi $api) {}

    /** Saytning internetdan ko'rinadigan manzili (ngrok yoki domen). */
    public function site(): string
    {
        $url = (string) config('telegram.public_url');

        if ($url === '') {
            $webapp = rtrim((string) config('telegram.webapp_url'), '/');
            $url = $webapp !== '' ? (string) preg_replace('#/tma$#', '', $webapp) : (string) config('app.url');
        }

        return rtrim($url, '/');
    }

    /** Mini App manzili, masalan app('orders/5'). */
    public function app(string $path = ''): string
    {
        $base = rtrim((string) config('telegram.webapp_url'), '/');
        $base = $base !== '' ? $base : $this->site().'/tma';

        return $path === '' ? $base : $base.'/'.ltrim($path, '/');
    }

    /** Telegram tugmalari faqat HTTPS manzilni qabul qiladi. */
    public function isPublic(string $url): bool
    {
        return str_starts_with($url, 'https://');
    }

    public function botUsername(): ?string
    {
        $username = ltrim((string) config('telegram.bot_username'), '@');
        if ($username !== '') {
            return $username;
        }

        $cached = Cache::get('telegram.bot_username');
        if (is_string($cached)) {
            return $cached;
        }

        $me = $this->api->call('getMe');
        $username = $me['result']['username'] ?? null;
        if (! is_string($username)) {
            return null;
        }

        Cache::put('telegram.bot_username', $username, now()->addDay());

        return $username;
    }
}
EOF

swap app/Services/TelegramAuthService.php "$OLD37" "$NEW37"
swap app/Services/TelegramAuthService.php "$OLD38" "$NEW38"
swap app/Services/TelegramAuthService.php "$OLD39" "$NEW39"
cat > app/Services/TelegramLinkService.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\TelegramToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Sayt hisobi bilan Telegramni ulash: bir odam uch joyda (sayt, bot, Mini App) bitta hisob. */
class TelegramLinkService
{
    public const LINK = 'link';

    public const LOGIN = 'login';

    /** Daqiqada. */
    private const TTL = [self::LINK => 10, self::LOGIN => 5];

    public function __construct(private AccountMerger $merger) {}

    /** Yangi token beradi (shu maqsaddagi eskisi bekor bo'ladi). */
    public function issue(User $user, string $purpose): string
    {
        $plain = Str::random(40);

        TelegramToken::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->where('purpose', $purpose))
            ->delete();
        TelegramToken::query()->where('expires_at', '<', now()->subDay())->delete();

        TelegramToken::query()->create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addMinutes(self::TTL[$purpose]),
        ]);

        return $plain;
    }

    /** Tokenni ishlatmasdan tekshiradi. */
    public function peek(string $plain, string $purpose): ?User
    {
        $token = $this->valid($plain, $purpose)->first();
        $user = $token?->user;

        return $user?->is_active ? $user : null;
    }

    /** Tokenni bir marta ishlatadi: parallel ikki so'rovdan faqat bittasi o'tadi. */
    public function consume(string $plain, string $purpose): ?User
    {
        $user = $this->peek($plain, $purpose);

        if (! $user || $this->valid($plain, $purpose)->update(['used_at' => now()]) !== 1) {
            return null;
        }

        return $user;
    }

    /**
     * Telegram foydalanuvchisini sayt hisobiga ulaydi. Shu Telegramda avtomatik hisob ochilgan bo'lsa,
     * uning ma'lumotlari sayt hisobiga ko'chiriladi.
     */
    public function link(User $account, int $telegramId, ?string $username = null): User
    {
        if (! $account->is_active) {
            $this->fail('This account is disabled.');
        }

        // Parolsiz kirish faqat mijozlarga (PasswordlessGuard bilan bir xil qoida).
        if (! $account->hasRole(UserRole::Customer)) {
            $this->fail('Staff and partner accounts cannot be connected to Telegram.');
        }

        return DB::transaction(function () use ($account, $telegramId, $username): User {
            $holder = User::query()->where('telegram_id', $telegramId)->lockForUpdate()->first();

            if ($holder && ! $holder->is($account)) {
                if (! $holder->isTelegramPlaceholder()) {
                    $this->fail('This Telegram is already connected to another account. Disconnect it there first.');
                }
                if (! $holder->is_active) {
                    $this->fail('This account is disabled.');
                }
                $this->merger->merge($holder, $account);
                $account->refresh();
            }

            $account->forceFill([
                'telegram_id' => $telegramId,
                'telegram_username' => $username === null ? $account->telegram_username : Str::limit($username, 64, ''),
            ])->save();

            return $account;
        });
    }

    public function disconnect(User $user): void
    {
        if ($user->email === null && ! $user->socialAccounts()->exists()) {
            $this->fail('Add your email first, otherwise you could not sign in again.');
        }

        TelegramToken::query()->where('user_id', $user->id)->delete();
        $user->forceFill(['telegram_id' => null, 'telegram_username' => null])->save();
    }

    private function valid(string $plain, string $purpose)
    {
        return TelegramToken::query()
            ->where('token_hash', hash('sha256', $plain))
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->where('expires_at', '>', now());
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['telegram' => $message]);
    }
}
EOF

mkdir -p app/Support
cat > app/Support/DeliveryAddress.php <<'EOF'
<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Buyurtma manzili matni: sayt, Mini App va bot bir xil ko'rinishda saqlaydi. */
final class DeliveryAddress
{
    /**
     * Shahar ALOHIDA oxirida qoladi: hamkor panelidagi "City" ustuni (OrderItemResource)
     * manzilning oxirgi ", " dan keyingi qismini shahar deb oladi.
     *
     * @param  array<string, mixed>  $data
     */
    public static function format(array $data): string
    {
        $head = collect([
            trim($data['address'].' '.($data['house_number'] ?? '')),
            $data['apartment'] ?? null,
            ! empty($data['entrance']) ? 'entrance '.$data['entrance'] : null,
            ! empty($data['floor']) ? 'floor '.$data['floor'] : null,
            $data['district'] ?? null,
        ])->filter()->implode(', ');

        $tail = ', '.$data['city'];

        return Str::limit($head, 255 - mb_strlen($tail), '').$tail;
    }
}
EOF

swap config/telegram.php "$OLD40" "$NEW40"
swap config/telegram.php "$OLD41" "$NEW41"
rm database/migrations/2026_11_27_180000_add_has_password_to_users_table.php
rm database/migrations/2026_11_27_181000_add_telegram_notifications_to_users_table.php
mkdir -p database/migrations
cat > database/migrations/2026_12_05_100000_add_telegram_account_fields.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Oldingi vaqtinchalik migratsiyalar ba'zi ustunlarni qo'shib bo'lgan bo'lishi mumkin: bor ustun qayta qo'shilmaydi.
        $hasPassword = Schema::hasColumn('users', 'has_password');
        $hasNotifications = Schema::hasColumn('users', 'telegram_notifications');
        $hasLocale = Schema::hasColumn('users', 'locale');

        Schema::table('users', function (Blueprint $table) use ($hasPassword, $hasNotifications, $hasLocale) {
            // false: hisob Telegramda yaratilgan va foydalanuvchi hali parol qo'ymagan.
            if (! $hasPassword) {
                $table->boolean('has_password')->default(true);
            }
            if (! $hasNotifications) {
                $table->boolean('telegram_notifications')->default(true);
            }
            if (! $hasLocale) {
                $table->string('locale', 5)->nullable();
            }
        });

        // Eski ustunning standarti "o'chiq" edi: buyurtma xabarlari yoqiq bo'lishi kerak.
        if ($hasNotifications) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('telegram_notifications')->default(true)->change();
            });
            DB::table('users')->update(['telegram_notifications' => true]);
        }

        // Telegramda ochilgan (emaili yo'q) hisoblarda foydalanuvchi biladigan parol yo'q.
        DB::table('users')->whereNotNull('telegram_id')->whereNull('email')->update(['has_password' => false]);

        Schema::create('telegram_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('purpose', 16);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['has_password', 'telegram_notifications', 'locale']);
        });
    }
};
EOF

mkdir -p lang/en
cat > lang/en/notify.php <<'EOF'
<?php

return [
    'order_placed' => "✅ <b>Order :number received</b>\n\n:items\n\n💰 Total: <b>$:total</b>\n📍 :address\n\nWe will message you here when its status changes.",
    'status' => [
        'pending' => "🕒 Order <b>:number</b> is back in the queue.",
        'processing' => "👨‍🍳 Order <b>:number</b> is being prepared.",
        'shipped' => "🚚 Order <b>:number</b> is on the way. Keep your phone close.",
        'completed' => "🎉 Order <b>:number</b> was delivered. Thank you!",
        'cancelled' => "❌ Order <b>:number</b> was cancelled ($:total).",
    ],
    'view_order' => '📦 View order',
    'open_app' => '🛍 Mini App',
    'support' => "💬 <b>Support:</b>\n:body",
    'reply' => '✍️ Reply',
    'linked' => "🔗 Done, <b>:name</b>! The website, the bot and the Mini App are now one account.",
];
EOF

mkdir -p lang/ru
cat > lang/ru/notify.php <<'EOF'
<?php

return [
    'order_placed' => "✅ <b>Заказ :number принят</b>\n\n:items\n\n💰 Итого: <b>$:total</b>\n📍 :address\n\nМы сообщим здесь, когда статус изменится.",
    'status' => [
        'pending' => "🕒 Заказ <b>:number</b> снова в очереди.",
        'processing' => "👨‍🍳 Заказ <b>:number</b> собирается.",
        'shipped' => "🚚 Заказ <b>:number</b> в пути. Держите телефон рядом.",
        'completed' => "🎉 Заказ <b>:number</b> доставлен. Спасибо за покупку!",
        'cancelled' => "❌ Заказ <b>:number</b> отменён ($:total).",
    ],
    'view_order' => '📦 Открыть заказ',
    'open_app' => '🛍 Mini App',
    'support' => "💬 <b>Оператор:</b>\n:body",
    'reply' => '✍️ Ответить',
    'linked' => "🔗 Готово, <b>:name</b>! Сайт, бот и Mini App теперь один аккаунт.",
];
EOF

mkdir -p lang/uz
cat > lang/uz/notify.php <<'EOF'
<?php

return [
    'order_placed' => "✅ <b>Buyurtma :number qabul qilindi</b>\n\n:items\n\n💰 Jami: <b>$:total</b>\n📍 :address\n\nHolati o'zgarsa shu yerga xabar beramiz.",
    'status' => [
        'pending' => "🕒 Buyurtma <b>:number</b> navbatga qaytarildi.",
        'processing' => "👨‍🍳 Buyurtma <b>:number</b> tayyorlanmoqda.",
        'shipped' => "🚚 Buyurtma <b>:number</b> yo'lga chiqdi. Telefoningiz yoningizda bo'lsin.",
        'completed' => "🎉 Buyurtma <b>:number</b> yetkazildi. Xaridingiz uchun rahmat!",
        'cancelled' => "❌ Buyurtma <b>:number</b> bekor qilindi ($:total).",
    ],
    'view_order' => "📦 Buyurtmani ko'rish",
    'open_app' => '🛍 Mini App',
    'support' => "💬 <b>Operator:</b>\n:body",
    'reply' => '✍️ Javob yozish',
    'linked' => "🔗 Tayyor, <b>:name</b>! Sayt, bot va Mini App endi bitta hisob.",
];
EOF

swap phpunit.xml "$OLD42" "$NEW42"
swap resources/views/pages/order.blade.php "$OLD43" "$NEW43"
swap resources/views/pages/profile.blade.php "$OLD44" "$NEW44"
swap resources/views/pages/profile.blade.php "$OLD45" "$NEW45"
swap resources/views/pages/settings.blade.php "$OLD46" "$NEW46"
mkdir -p resources/views/partials
cat > resources/views/partials/settings-telegram.blade.php <<'EOF'
{{-- TELEGRAM: sayt hisobi, bot va Mini App bitta hisob bo'ladi --}}
<section class="dark-glass-card rounded-3xl p-6" id="telegram">
    <h2 class="font-display font-bold text-xl text-text-crisp"><i class="bi bi-telegram text-primary"></i> Telegram</h2>

    @error('telegram')
        <p class="mt-3 text-sm text-red-400" role="alert">{{ $message }}</p>
    @enderror

    @if ($user->telegram_id)
        <p class="mt-2 text-sm text-text-muted">
            Connected{{ $user->telegram_username ? ' as @'.$user->telegram_username : '' }}.
            Your cart, favorites and orders are the same on the website, in the bot and in the Mini App.
        </p>
    @elseif (! $user->hasRole(\App\Enums\UserRole::Customer))
        <p class="mt-2 text-sm text-text-muted">Staff and partner accounts sign in with email and password only. Use a customer account to connect Telegram.</p>
    @else
        <p class="mt-2 text-sm text-text-muted">Connect your Telegram to use one account on the website, in the bot and in the Mini App, and to get order updates.</p>

        @if (session('telegram_link'))
            <div class="mt-4 rounded-2xl border border-primary/30 bg-primary/10 p-4">
                <a href="{{ session('telegram_link') }}" target="_blank" rel="noopener" class="water-ripple-target inline-block rounded-full bg-primary px-5 py-2.5 font-display text-xs font-bold uppercase tracking-wider text-black">Open Telegram</a>
                <p class="mt-3 text-xs text-text-muted">Then press <b>Start</b> and confirm. The link works once, for 10 minutes. If the button does nothing, send this to the bot:</p>
                <code class="mt-1 block break-all text-xs text-text-crisp">{{ session('telegram_command') }}</code>
            </div>
        @endif

        <form method="POST" action="{{ route('settings.telegram.connect') }}" class="mt-4">
            @csrf
            <button type="submit" class="water-ripple-target rounded-full border border-primary/40 bg-primary/10 px-5 py-2.5 font-display text-xs font-bold uppercase tracking-wider text-primary transition-colors hover:bg-primary hover:text-black">{{ session('telegram_link') ? 'Get a new link' : 'Connect Telegram' }}</button>
        </form>
    @endif

    <form method="POST" action="{{ route('settings.telegram.update') }}" class="mt-5 flex flex-wrap items-center gap-4">
        @csrf
        @method('PUT')
        <label class="flex items-center gap-2 text-sm text-text-crisp">
            <input type="checkbox" name="telegram_notifications" value="1" @checked($user->telegram_notifications) class="h-4 w-4 rounded border-border-glass bg-surface-carbon text-primary">
            Order updates in Telegram
        </label>
        <label class="flex items-center gap-2 text-sm text-text-crisp">
            Bot language
            <select name="locale" class="rounded-xl border border-border-glass bg-surface-carbon py-1.5 pl-3 pr-8 text-sm text-text-crisp">
                @foreach (['uz' => "O'zbekcha", 'ru' => 'Русский', 'en' => 'English'] as $code => $name)
                    <option value="{{ $code }}" @selected(($user->locale ?? config('telegram.default_locale')) === $code)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="rounded-full border border-border-glass px-4 py-1.5 text-xs font-bold text-text-muted transition-colors hover:border-primary/40 hover:text-primary">Save</button>
    </form>

    @if ($user->telegram_id)
        <form method="POST" action="{{ route('settings.telegram.disconnect') }}" class="mt-4" onsubmit="return confirm('Disconnect Telegram from this account?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="rounded-full border border-red-400/40 px-4 py-1.5 text-xs font-bold text-red-300 transition-colors hover:bg-red-500/10">Disconnect Telegram</button>
        </form>
    @endif
</section>
EOF

mkdir -p resources/views/telegram
cat > resources/views/telegram/login.blade.php <<'EOF'
@extends('layouts.app')

@section('title', 'Sign in with Telegram - FoodMart')

@section('content')
<div class="mx-auto max-w-md py-10">
    <div class="dark-glass-card rounded-3xl p-8 text-center">
        <i class="bi bi-telegram text-4xl text-primary"></i>

        @if ($account)
            <h1 class="mt-4 font-display font-extrabold text-2xl text-text-crisp">Continue as {{ $account->name }}?</h1>
            <p class="mt-2 text-sm text-text-muted">This one-time link was sent to your Telegram. Do not share it with anyone.</p>

            <form method="POST" action="{{ route('telegram.login.store', $token) }}" class="mt-6">
                @csrf
                <button type="submit" class="water-ripple-target w-full rounded-full bg-primary hover:bg-emerald-400 py-3 font-display text-xs font-bold uppercase tracking-wider text-black transition-colors">Sign in</button>
            </form>
        @else
            <h1 class="mt-4 font-display font-extrabold text-2xl text-text-crisp">This link has expired</h1>
            <p class="mt-2 text-sm text-text-muted">Ask the bot for a new link and open it within 5 minutes.</p>
            <a href="{{ route('home') }}" class="mt-6 inline-block font-bold text-primary hover:underline">Back to the shop</a>
        @endif
    </div>
</div>
@endsection
EOF

mkdir -p resources/views/tma
cat > resources/views/tma/email-verify.blade.php <<'EOF'
@extends('tma.layout')

@section('title', 'Verify email')
@section('back', route('tma.profile'))

@section('content')
<h1>Verify your email</h1>
<p class="muted">We sent a 6-digit code to <b>{{ $email }}</b>. Your email changes only after you enter it.</p>

<form method="POST" action="{{ route('tma.profile.email.confirm') }}" class="panel" data-once>
    @csrf
    <label class="field"><span>6-digit code</span>
        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="12" pattern="[0-9 ]*" required>
    </label>
    <button type="submit" class="btn btn-block">Verify email</button>
</form>

<form method="POST" action="{{ route('tma.profile.email.store') }}" data-once>
    @csrf
    <input type="hidden" name="email" value="{{ $email }}">
    <button type="submit" class="btn btn-ghost btn-block">Send a new code</button>
</form>
@endsection
EOF

swap resources/views/tma/order.blade.php "$OLD47" "$NEW47"
swap resources/views/tma/order.blade.php "$OLD48" "$NEW48"
swap resources/views/tma/profile.blade.php "$OLD49" "$NEW49"
swap resources/views/tma/profile.blade.php "$OLD50" "$NEW50"
swap resources/views/tma/profile.blade.php "$OLD51" "$NEW51"
mkdir -p routes
cat > routes/telegram.php <<'EOF'
<?php

use App\Http\Controllers\TelegramAccountController;
use Illuminate\Support\Facades\Route;

// Botdagi "Saytni ochish" havolasi (bir martalik).
Route::get('telegram/login/{token}', [TelegramAccountController::class, 'showLogin'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1,tg-login')->name('telegram.login');
Route::post('telegram/login/{token}', [TelegramAccountController::class, 'login'])
    ->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,tg-login-post')->name('telegram.login.store');

Route::middleware('auth')->prefix('settings/telegram')->name('settings.telegram.')->group(function () {
    Route::post('/', [TelegramAccountController::class, 'connect'])->middleware('throttle:10,1,tg-connect')->name('connect');
    Route::put('/', [TelegramAccountController::class, 'update'])->name('update');
    Route::delete('/', [TelegramAccountController::class, 'disconnect'])->name('disconnect');
});
EOF

swap routes/tma.php "$OLD52" "$NEW52"
swap routes/tma.php "$OLD53" "$NEW53"
swap routes/tma.php "$OLD54" "$NEW54"
swap routes/web.php "$OLD55" "$NEW55"
swap routes/web.php "$OLD56" "$NEW56"
swap tests/Feature/TelegramMiniAppTest.php "$OLD57" "$NEW57"
swap tests/Feature/TelegramMiniAppTest.php "$OLD58" "$NEW58"
swap tests/Feature/TelegramMiniAppTest.php "$OLD59" "$NEW59"
mkdir -p tests/Feature
cat > tests/Feature/TelegramAccountTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\SenderType;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TelegramToken;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\CommentService;
use App\Services\SupportChatService;
use App\Services\TelegramLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TelegramAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.bot_token' => '123456:TEST-bot-token',
            'telegram.bot_username' => 'foodmart_test_bot',
            'geocoding.require_pin' => false,
        ]);

        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
    }

    private function placeholder(int $telegramId = 900): User
    {
        $user = User::factory()->create(['name' => 'Tg Person', 'email' => null]);
        $user->forceFill(['telegram_id' => $telegramId, 'has_password' => false])->save();

        return $user;
    }

    private function linked(int $telegramId = 700, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill(['telegram_id' => $telegramId, 'locale' => 'en'])->save();

        return $user;
    }

    private function order(User $user, array $attributes = []): Order
    {
        return Order::query()->create($attributes + [
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'status' => OrderStatus::Pending,
            'total_price' => '10.00',
            'phone' => '+998901234567',
            'address' => 'Old street, Tashkent',
            'delivery_city' => 'Tashkent',
            'delivery_street' => 'Old street',
            'delivery_lat' => 41.3,
            'delivery_lng' => 69.2,
        ]);
    }

    private function assertSentTo(int $chatId, string $needle): void
    {
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === $chatId
            && str_contains($request['text'], $needle));
    }

    public function test_link_token_is_single_use_and_expires(): void
    {
        $links = app(TelegramLinkService::class);
        $user = User::factory()->create();

        $token = $links->issue($user, TelegramLinkService::LINK);

        $this->assertDatabaseMissing('telegram_tokens', ['token_hash' => $token]);
        $this->assertNull($links->consume($token, TelegramLinkService::LOGIN));
        $this->assertTrue($user->is($links->consume($token, TelegramLinkService::LINK)));
        $this->assertNull($links->consume($token, TelegramLinkService::LINK));

        $second = $links->issue($user, TelegramLinkService::LINK);
        $this->travel(11)->minutes();
        $this->assertNull($links->consume($second, TelegramLinkService::LINK));
    }

    public function test_linking_moves_everything_from_the_telegram_account(): void
    {
        $account = User::factory()->create(['phone' => null]);
        $temp = $this->placeholder(900);
        $temp->update(['phone' => '+998900000000']);
        $variant = ProductVariant::factory()->create(['stock' => 20]);
        $product = Product::factory()->create();

        $temp->carts()->create()->items()->create(['product_variant_id' => $variant->id, 'quantity' => 2]);
        $account->carts()->create()->items()->create(['product_variant_id' => $variant->id, 'quantity' => 1]);
        WishlistItem::query()->create(['user_id' => $temp->id, 'product_id' => $product->id]);
        $order = $this->order($temp);
        app(CommentService::class)->add($account, $product, 'Good', 5);
        app(CommentService::class)->add($temp, $product, 'Bad', 1);
        $chat = app(SupportChatService::class);
        $conversation = $chat->openOrCreate($temp, null);
        $chat->send($conversation, 'Hello', SenderType::Customer, $temp->id);

        app(TelegramLinkService::class)->link($account, 900, 'person');

        $this->assertModelMissing($temp);
        $account->refresh();
        $this->assertSame(900, (int) $account->telegram_id);
        $this->assertSame('person', $account->telegram_username);
        $this->assertSame('+998900000000', $account->phone);
        $this->assertSame(1, $account->carts()->count());
        $this->assertSame(3, (int) $account->carts()->firstOrFail()->items()->firstOrFail()->quantity);
        $this->assertDatabaseHas('wishlist_items', ['user_id' => $account->id, 'product_id' => $product->id]);
        $this->assertSame($account->id, $order->refresh()->user_id);
        $this->assertSame(2, $product->comments()->where('user_id', $account->id)->count());
        $this->assertSame(1, $product->refresh()->rating_count);
        $this->assertSame($account->id, $conversation->refresh()->user_id);
    }

    public function test_a_real_account_is_never_removed_by_linking(): void
    {
        $owner = $this->linked(700);
        $other = User::factory()->create();

        try {
            app(TelegramLinkService::class)->link($other, 700);
            $this->fail('Linking must be refused.');
        } catch (ValidationException) {
            $this->assertModelExists($owner);
            $this->assertNull($other->refresh()->telegram_id);
        }
    }

    public function test_settings_offers_a_connect_link(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/settings')->assertOk()->assertSee('Connect Telegram');

        $this->post('/settings/telegram')->assertRedirect(route('settings').'#telegram')
            ->assertSessionHas('telegram_link', fn (string $link) => str_starts_with($link, 'https://t.me/foodmart_test_bot?start=link_'));

        $this->assertSame(1, TelegramToken::query()->where('user_id', $user->id)->count());
        $this->get('/settings')->assertSee('Open Telegram');
    }

    public function test_connect_reports_a_missing_bot(): void
    {
        config(['telegram.bot_token' => null]);

        $this->actingAs(User::factory()->create())->from('/settings')->post('/settings/telegram')
            ->assertSessionHasErrors('telegram');
    }

    public function test_language_notifications_and_disconnect_settings(): void
    {
        $user = $this->linked();

        $this->actingAs($user)->put('/settings/telegram', ['locale' => 'ru'])->assertRedirect();
        $this->assertSame('ru', $user->refresh()->locale);
        $this->assertFalse($user->telegram_notifications);

        $this->put('/settings/telegram', ['locale' => 'de'])->assertSessionHasErrors('locale');

        $this->delete('/settings/telegram')->assertRedirect();
        $this->assertNull($user->refresh()->telegram_id);

        $temp = $this->placeholder(901);
        $this->actingAs($temp)->delete('/settings/telegram')->assertSessionHasErrors('telegram');
        $this->assertSame(901, (int) $temp->refresh()->telegram_id);
    }

    public function test_login_link_needs_a_button_press_and_works_once(): void
    {
        $user = $this->linked();
        $token = app(TelegramLinkService::class)->issue($user, TelegramLinkService::LOGIN);

        $this->get("/telegram/login/{$token}")->assertOk()->assertSee('Continue as');
        $this->get("/telegram/login/{$token}")->assertOk()->assertSee('Continue as');
        $this->assertGuest();

        $this->post("/telegram/login/{$token}")->assertRedirect(route('profile'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->post("/telegram/login/{$token}")->assertRedirect(route('telegram.login', $token));
        $this->assertGuest();
        $this->get("/telegram/login/{$token}")->assertSee('This link has expired');
    }

    public function test_staff_accounts_never_use_telegram_sign_in(): void
    {
        $admin = User::factory()->admin()->create();
        $links = app(TelegramLinkService::class);

        $this->actingAs($admin)->get('/settings')->assertOk()->assertDontSee('Connect Telegram');
        $this->post('/settings/telegram')->assertSessionHasErrors('telegram');
        $this->post('/logout');

        try {
            $links->link($admin, 555);
            $this->fail('Staff accounts must not be linked.');
        } catch (ValidationException) {
            $this->assertNull($admin->refresh()->telegram_id);
        }

        $token = $links->issue($admin, TelegramLinkService::LOGIN);
        $this->post("/telegram/login/{$token}");
        $this->assertGuest();
    }

    public function test_orders_are_announced_in_telegram(): void
    {
        $user = $this->linked(700);
        $variant = ProductVariant::factory()->create(['stock' => 5, 'discount_percentage' => null]);

        $this->actingAs($user)->postJson('/cart/items', ['variant_id' => $variant->id])->assertOk();
        $this->post('/checkout', [
            'name' => 'Ali', 'phone' => '+998901234567', 'city' => 'Tashkent', 'address' => 'Navoi 1',
            'delivery_method' => 'express', 'payment_method' => 'cod',
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSentTo(700, "Order {$order->number} received");

        $order->update(['status' => OrderStatus::Shipped]);
        $this->assertSentTo(700, 'is on the way');

        $order->cancel();
        $this->assertSentTo(700, 'was cancelled');
    }

    public function test_notifications_can_be_switched_off(): void
    {
        $user = $this->linked();
        $user->forceFill(['telegram_notifications' => false])->save();

        $this->order($user)->update(['status' => OrderStatus::Processing]);

        Http::assertNothingSent();
    }

    public function test_operator_replies_reach_telegram(): void
    {
        $user = $this->linked(700);
        $chat = app(SupportChatService::class);
        $conversation = $chat->openOrCreate($user, null);

        $chat->send($conversation, 'Question', SenderType::Customer, $user->id);
        Http::assertNothingSent();

        $chat->send($conversation, 'The courier is <near>', SenderType::Operator);
        $this->assertSentTo(700, 'The courier is &lt;near&gt;');
    }

    public function test_telegram_account_can_add_email_and_password_later(): void
    {
        $user = $this->placeholder();

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Set a password')->assertSee('No email added');
        $this->put('/profile', ['name' => 'New', 'email' => 'typed@example.test'])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->isTelegramPlaceholder());
        $user->forceFill(['email' => 'real@example.test', 'email_verified_at' => now()])->save();
        $this->put('/profile/password', ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue($user->has_password);
        $this->assertSame('real@example.test', $user->email);
        $this->assertTrue(Hash::check('a-new-password', $user->password));
    }

    public function test_pending_orders_can_be_edited_by_their_owner(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user);

        $this->actingAs($user)->put("/orders/{$order->id}", [
            'phone' => '+998 90 999 99 99', 'city' => 'Tashkent', 'address' => 'Old street', 'note' => 'Ring twice',
        ])->assertSessionHasNoErrors();

        $order->refresh();
        $this->assertSame('Ring twice', $order->note);
        $this->assertNotNull($order->delivery_lat);

        $this->put("/orders/{$order->id}", ['city' => 'Samarkand', 'address' => 'Registan 1'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('Registan 1, Samarkand', $order->address);
        $this->assertNull($order->delivery_lat);

        $this->actingAs(User::factory()->create())->put("/orders/{$order->id}", ['note' => 'x'])->assertNotFound();

        $order->update(['status' => OrderStatus::Shipped]);
        $this->actingAs($user)->put("/orders/{$order->id}", ['note' => 'late'])->assertSessionHasErrors('order');
        $this->assertSame('Ring twice', $order->refresh()->note);
    }
}
EOF

rmdir database/migrations 2>/dev/null || true
echo "Fix 2 (bitta hisob va xabarnomalar): tayyor (46 fayl)."
