#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/lang/uz/money.php" ]; then echo "Avval s1-t1-money.sh ni yurgizing"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"
PL="$(mktemp)"

for f in lang/uz/bot.php lang/ru/bot.php lang/en/bot.php lang/uz/notify.php lang/ru/notify.php lang/en/notify.php; do
  mkdir -p "$BK/$(dirname "$f")"
  cp "$ROOT/$f" "$BK/$f"
  perl -pi -e 's/\$:(amount|fee|total)/:$1/g; s/:rate USD/:rate/g' "$ROOT/$f"
done

cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Basename qw(dirname);
use File::Path qw(make_path);
use File::Copy qw(copy);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

my @edits = (
  ['app/Services/Telegram/Bot/OrderScreen.php',
   q~.' = $'.number_format((float) $item->price * (float) $item->quantity, 2, '.', '');~,
   q~.' = '.\App\Support\Money::display((float) $item->price * (float) $item->quantity);~],
  ['app/Services/Telegram/Bot/OrderScreen.php',
   q~['amount' => $order->subtotal]~,
   q~['amount' => \App\Support\Money::display($order->subtotal)]~],
  ['app/Services/Telegram/Bot/OrderScreen.php',
   q~['amount' => $order->delivery_fee]~,
   q~['amount' => \App\Support\Money::display($order->delivery_fee)]~],
  ['app/Services/Telegram/Bot/OrderScreen.php',
   q~['amount' => $order->total_price]~,
   q~['amount' => \App\Support\Money::display($order->total_price)]~],

  ['app/Services/Telegram/Bot/CartScreen.php',
   q~")\n{$item['qty']} × \${$item['price']} = <b>\${$item['line_total']}</b>"~,
   q~")\n{$item['qty']} × ".\App\Support\Money::display($item['price']).' = <b>'.\App\Support\Money::display($item['line_total']).'</b>'~],
  ['app/Services/Telegram/Bot/CartScreen.php',
   q~") — \${$item['price']}"~,
   q~") — ".\App\Support\Money::display($item['price'])~],
  ['app/Services/Telegram/Bot/CartScreen.php',
   q~['amount' => $cart['subtotal']]~,
   q~['amount' => \App\Support\Money::display($cart['subtotal'])]~],
  ['app/Services/Telegram/Bot/CartScreen.php',
   q~['amount' => $cart['tax']]~,
   q~['amount' => \App\Support\Money::display($cart['tax'])]~],
  ['app/Services/Telegram/Bot/CartScreen.php',
   q~['amount' => $cart['remaining']]~,
   q~['amount' => \App\Support\Money::display($cart['remaining'])]~],
  ['app/Services/Telegram/Bot/CartScreen.php',
   q~['amount' => $cart['total']]~,
   q~['amount' => \App\Support\Money::display($cart['total'])]~],

  ['app/Services/Telegram/Bot/CheckoutFlow.php',
   q~'$'.Money::format($fee)~,
   q~\App\Support\Money::display(Money::format($fee))~],
  ['app/Services/Telegram/Bot/CheckoutFlow.php',
   q~'fee' => Money::format($fee),~,
   q~'fee' => \App\Support\Money::display(Money::format($fee)),~],
  ['app/Services/Telegram/Bot/CheckoutFlow.php',
   q~'total' => Money::format($cart['subtotal_cents'] + $tax + $fee),~,
   q~'total' => \App\Support\Money::display(Money::format($cart['subtotal_cents'] + $tax + $fee)),~],

  ['app/Services/Telegram/TelegramNotifier.php',
   q~'total' => $order->total_price,~,
   q~'total' => \App\Support\Money::display($order->total_price),~],
  ['app/Services/Telegram/CourierOrderNotifier.php',
   q~'total' => $order->cash_due,~,
   q~'total' => \App\Support\CourierText::money($order->cash_due),~],
  ['app/Services/Telegram/Bot/StaffScreen.php',
   q~'rate' => $courier->delivery_rate,~,
   q~'rate' => \App\Support\Money::display($courier->delivery_rate),~],

  ['app/Services/Telegram/Bot/CatalogScreen.php',
   q~' — $'.$variant->final_price.~,
   q~' — '.\App\Support\Money::display($variant->final_price).~],
  ['app/Services/Telegram/Bot/CatalogScreen.php',
   q~<b>$'.$variant->final_price.'</b>'~,
   q~<b>'.\App\Support\Money::display($variant->final_price).'</b>'~],
  ['app/Services/Telegram/Bot/CatalogScreen.php',
   q~' <s>$'.$variant->price.'</s>'~,
   q~' <s>'.\App\Support\Money::display($variant->price).'</s>'~],
  ['app/Services/Telegram/Bot/CatalogScreen.php',
   q~"➕ {$v->name} — \${$v->final_price}"~,
   q~'➕ '.$v->name.' — '.\App\Support\Money::display($v->final_price)~],

  ['app/Services/Telegram/Bot/OrderScreen.php',
   q~"{$order->number} · \${$order->total_price} · "~,
   q~"{$order->number} · ".\App\Support\Money::display($order->total_price).' · '~],
  ['app/Services/Telegram/Bot/CheckoutFlow.php',
   q~' = $'.$item['line_total']~,
   q~' = '.\App\Support\Money::display($item['line_total'])~],
);

my %done;
for my $e (@edits) {
  my ($file, $old, $new) = @$e;
  my $path = "$root/$file";
  die "Fayl yo'q: $file\n" unless -f $path;
  open(my $in, '<:raw', $path) or die "O'qib bo'lmadi: $file\n";
  local $/;
  my $txt = <$in>;
  close $in;
  next if index($txt, $new) >= 0;
  die "Anchor topilmadi: $file => $old\n" if index($txt, $old) < 0;
  unless ($done{$file}++) {
    make_path("$bk/" . dirname($file));
    copy($path, "$bk/$file");
  }
  my $pos = 0;
  while (($pos = index($txt, $old, $pos)) >= 0) {
    substr($txt, $pos, length($old), $new);
    $pos += length($new);
  }
  open(my $out, '>:raw', $path) or die "Yozib bo'lmadi: $file\n";
  print $out $txt;
  close $out;
}
print "PHP o'zgarishlari qo'llandi.\n";
EOF

ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

mkdir -p "$ROOT/tests/Feature"
cat > "$ROOT/tests/Feature/BotMoneyTextTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Support\Money;
use Tests\TestCase;

class BotMoneyTextTest extends TestCase
{
    public function test_lang_files_have_no_dollar_placeholders(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            foreach (['bot', 'notify'] as $file) {
                $text = (string) file_get_contents(lang_path("{$locale}/{$file}.php"));

                $this->assertStringNotContainsString('$:', $text, "{$locale}/{$file}.php");
                $this->assertStringNotContainsString(':rate USD', $text, "{$locale}/{$file}.php");
            }
        }
    }

    public function test_cart_total_line_shows_som(): void
    {
        app()->setLocale('uz');

        $line = __('bot.cart.total', ['amount' => Money::display(150000)]);

        $this->assertStringContainsString("150 000 so'm", $line);
        $this->assertStringNotContainsString('$', $line);
    }

    public function test_order_placed_notification_shows_som(): void
    {
        $text = __('notify.order_placed', [
            'number' => 'FM-00001',
            'items' => '• Olma',
            'total' => Money::display(250000),
            'address' => 'Toshkent',
        ], 'uz');

        $this->assertStringContainsString("250 000 so'm", $text);
        $this->assertStringNotContainsString('$', $text);
    }
}
EOF

LEFT="$(cd "$ROOT" && grep -rnE "'\\\$'|\\\\\\\$\{|' — \\\$|\\\$'\." app/Services app/Http app/Support 2>/dev/null || true)"
if [ -n "$LEFT" ]; then echo "Qolgan \$ joylar (qo'lda ko'ring):"; echo "$LEFT"; else echo "app/Services, Http, Support da \$ qolmadi."; fi

echo
echo "T-S.4 tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan test --filter=BotMoneyTextTest"
echo "  ./vendor/bin/sail artisan test --filter=TelegramBot"
echo "  ./vendor/bin/sail artisan test --filter=TelegramShop"
echo "Eslatma: botda matnlarni tekshiradigan eski testlarda '\$12.50' kabi kutuvlar bo'lsa, ularni '12 500 so'm' ga moslang (yoki menga yuboring)."
