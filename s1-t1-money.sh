#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
bk() { mkdir -p "$ROOT/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$ROOT/$1" "$BK/$1"; fi; }
rep() {
  F="$ROOT/$1"
  if [ ! -f "$F" ]; then echo "Fayl yo'q: $1"; exit 1; fi
  if grep -qF -- "$3" "$F"; then return 0; fi
  bk "$1"
  OLD="$2" NEW="$3" perl -0pi -e 'BEGIN{$o=$ENV{OLD};$n=$ENV{NEW};$c=0} $c+=s/\Q$o\E/$n/; END{exit($c?0:3)}' "$F" || { echo "Anchor topilmadi: $1"; exit 1; }
}

bk app/Support/Money.php
cat > "$ROOT/app/Support/Money.php" <<'EOF'
<?php

namespace App\Support;

/**
 * Pulni butun sent (int) ko'rinishida hisoblaymiz: float xatolari bo'lmasin.
 * S1 bosqichi: bazadagi qiymat so'mda (masalan 15000.00), hisob-kitob (cents) o'zgarmaydi,
 * mijozga esa faqat display() orqali "15 000 so'm" ko'rinadi.
 */
final class Money
{
    public static function cents(string|int|float|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** Hisoblangan narxni butun so'mga yaxlitlaydi (chegirma foizi, soliq va h.k.). */
    public static function roundSom(string|int|float|null $amount): int
    {
        return (int) round((float) $amount);
    }

    /** Valyuta qo'shimchasi: lang/{uz,ru,en}/money.php dagi suffix. */
    public static function suffix(): string
    {
        return (string) __('money.suffix');
    }

    /** 1250000 -> "1 250 000 so'm" (bo'sh joy ajratgich, kasr yo'q, suffiks tilga qarab). */
    public static function display(string|int|float|null $amount): string
    {
        $value = self::roundSom($amount);
        $sign = $value < 0 ? '-' : '';

        return $sign.number_format(abs($value), 0, '', ' ').' '.self::suffix();
    }
}
EOF

bk app/Support/CourierText.php
cat > "$ROOT/app/Support/CourierText.php" <<'EOF'
<?php

namespace App\Support;

/** Kuryer ilovasidagi matn yordamchilari. */
final class CourierText
{
    /** "15000.00" -> "15 000 so'm" (yagona format: Money::display). */
    public static function money(string|int|float|null $amount): string
    {
        return Money::display($amount);
    }

    /** Buyurtma raqami: order.number bo'lsa o'sha, aks holda FM-00042. */
    public static function orderNumber(object $order): string
    {
        $number = $order->number ?? null;
        if ($number !== null && $number !== '') {
            return (string) $number;
        }

        return 'FM-'.str_pad((string) $order->getKey(), 5, '0', STR_PAD_LEFT);
    }
}
EOF

mkdir -p "$ROOT/lang/uz" "$ROOT/lang/ru" "$ROOT/lang/en"
cat > "$ROOT/lang/uz/money.php" <<'EOF'
<?php

return [
    'suffix' => 'so\'m',
    'free' => 'Bepul',
];
EOF
cat > "$ROOT/lang/ru/money.php" <<'EOF'
<?php

return [
    'suffix' => 'сум',
    'free' => 'Бесплатно',
];
EOF
cat > "$ROOT/lang/en/money.php" <<'EOF'
<?php

return [
    'suffix' => 'UZS',
    'free' => 'Free',
];
EOF

rep config/courier.php "env('COURIER_CURRENCY_PREFIX', '\$')" "env('COURIER_CURRENCY_PREFIX', '')"

bk config/shop.php
cat > "$ROOT/config/shop.php" <<'EOF'
<?php

return [
    // Shu summadan yuqori buyurtmada yetkazib berish bepul (so'm)
    'free_delivery_from' => (float) env('SHOP_FREE_DELIVERY_FROM', 200000),

    // 0.05 = 5%. 0 bo'lsa savatda soliq qatori ko'rinmaydi.
    'tax_rate' => (float) env('SHOP_TAX_RATE', 0),

    // fee: so'mda
    'delivery_methods' => [
        'express' => [
            'name' => 'Express (30-45 min)',
            'tag' => 'Priority',
            'text' => 'Direct dispatch within 30-45 minutes in a climate-sealed vehicle.',
            'fee' => 50000,
        ],
        'evening' => [
            'name' => 'Evening slot',
            'tag' => 'Batch',
            'text' => 'Tonight between 7:00 PM and 9:00 PM.',
            'fee' => 20000,
        ],
        'morning' => [
            'name' => 'Tomorrow morning',
            'tag' => 'Dawn',
            'text' => 'Tomorrow between 8:00 AM and 10:00 AM, freshly picked.',
            'fee' => 0,
        ],
    ],

    'payment_methods' => [
        'cod' => [
            'name' => 'Cash on delivery',
            'text' => 'Pay the courier in cash when the order arrives.',
            'icon' => 'bi-cash-coin',
        ],
        'card' => [
            'name' => 'Card to courier',
            'text' => 'Pay by card on the courier terminal.',
            'icon' => 'bi-credit-card-2-front',
        ],
    ],
];
EOF

mkdir -p "$ROOT/tests/Feature"
cat > "$ROOT/tests/Feature/MoneyDisplayTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Support\CourierText;
use App\Support\Money;
use Tests\TestCase;

class MoneyDisplayTest extends TestCase
{
    public function test_display_formats_with_spaces_and_uz_suffix(): void
    {
        app()->setLocale('uz');

        $this->assertSame("1 250 000 so'm", Money::display(1250000));
        $this->assertSame("15 000 so'm", Money::display('15000.00'));
        $this->assertSame("0 so'm", Money::display(null));
    }

    public function test_display_rounds_fraction_to_whole_som(): void
    {
        app()->setLocale('uz');

        $this->assertSame("15 001 so'm", Money::display('15000.60'));
        $this->assertSame(15001, Money::roundSom(15000.5));
    }

    public function test_suffix_follows_locale(): void
    {
        app()->setLocale('ru');
        $this->assertSame('15 000 сум', Money::display(15000));

        app()->setLocale('en');
        $this->assertSame('15 000 UZS', Money::display(15000));
    }

    public function test_courier_text_uses_money_display_without_dollar(): void
    {
        app()->setLocale('uz');

        $text = CourierText::money('12500.00');

        $this->assertSame("12 500 so'm", $text);
        $this->assertStringNotContainsString('$', $text);
    }

    public function test_shop_config_is_in_som(): void
    {
        $this->assertSame(200000.0, (float) config('shop.free_delivery_from'));
        $this->assertSame(50000, config('shop.delivery_methods.express.fee'));
        $this->assertSame(20000, config('shop.delivery_methods.evening.fee'));
    }
}
EOF

echo
echo "T-S.1 tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan test --filter=MoneyDisplayTest"
echo "  ./vendor/bin/sail artisan test --filter=Courier"
echo "  ./vendor/bin/sail artisan test --filter=Checkout"
echo "  ./vendor/bin/sail exec laravel.test ./vendor/bin/pint --dirty"
echo "Eslatma: config/shop.php qiymatlari so'mga o'tdi (bepul 200 000, express 50 000, evening 20 000); eski testlardagi 3.99/1.99/35 kutuvlari xato berishi mumkin."
