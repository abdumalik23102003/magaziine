#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/lang/uz/money.php" ]; then echo "Avval s1-t1-money.sh ni yurgizing"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"
PL="$(mktemp)"

cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Basename qw(dirname);
use File::Path qw(make_path);
use File::Copy qw(copy);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};
my $fmt = q~->formatStateUsing(fn ($state): string => \App\Support\Money::display($state))~;

my @edits = (
  ['app/Filament/Partner/Resources/Orders/OrderItemResource.php', q~->money('USD')~, $fmt],
  ['app/Filament/Resources/Couriers/Tables/CouriersTable.php', q~->money('USD')~, $fmt],
  ['app/Filament/Resources/Orders/Tables/OrdersTable.php', q~->money('USD')~, $fmt],
  ['app/Filament/Resources/Orders/RelationManagers/ItemsRelationManager.php', q~->money('USD')~, $fmt],
  ['app/Filament/Resources/Products/RelationManagers/VariantsRelationManager.php', q~->money('USD')~, $fmt],

  ['app/Filament/Resources/Couriers/Actions/CourierActions.php', q~Har yetkazish uchun haq (USD)~, q~Har yetkazish uchun haq (so\'m)~],
  ['app/Filament/Resources/Couriers/Schemas/CourierForm.php', q~Har yetkazish uchun haq (USD)~, q~Har yetkazish uchun haq (so\'m)~],

  ['app/Filament/Resources/Orders/Schemas/OrderForm.php', q~->prefix('$')~, q~->suffix(\App\Support\Money::suffix())~],
  ['app/Filament/Resources/Products/RelationManagers/VariantsRelationManager.php', q~->prefix('$')~, q~->suffix(\App\Support\Money::suffix())~],

  ['app/Filament/Partner/Widgets/PartnerStats.php',
   q~'$'.number_format($partners->salesLast30Days($user), 2)~,
   q~\App\Support\Money::display($partners->salesLast30Days($user))~],
  ['app/Filament/Widgets/AdminOverview.php',
   q~'$'.number_format($s['sales'], 2)~,
   q~\App\Support\Money::display($s['sales'])~],
  ['app/Filament/Widgets/ShopStats.php',
   q~'$'.number_format((float) $revenue, 2)~,
   q~\App\Support\Money::display($revenue)~],

  ['app/Models/ProductVariant.php',
   q~$price = round($price * (100 - $discount) / 100, 2);~,
   q~$price = (float) \App\Support\Money::roundSom($price * (100 - $discount) / 100);~],

  ['database/seeders/CourierSeeder.php', q~CourierVehicle::Moto, '2.50'~, q~CourierVehicle::Moto, '35000'~],
  ['database/seeders/CourierSeeder.php', q~CourierVehicle::Car, '3.00'~, q~CourierVehicle::Car, '50000'~],
  ['database/seeders/CourierSeeder.php', q~CourierVehicle::Bike, '1.50'~, q~CourierVehicle::Bike, '35000'~],
  ['database/seeders/CourierSeeder.php', q~CourierVehicle::None, '1.00'~, q~CourierVehicle::None, '20000'~],
  ['database/seeders/CourierSeeder.php', q~'subtotal' => '10.00',~, q~'subtotal' => '150000',~],
  ['database/seeders/CourierSeeder.php', q~'tax' => '0.00',~, q~'tax' => '0',~],
  ['database/seeders/CourierSeeder.php', q~'delivery_fee' => '1.99',~, q~'delivery_fee' => '20000',~],
  ['database/seeders/CourierSeeder.php', q~'total_price' => '11.99',~, q~'total_price' => '170000',~],
  ['database/seeders/CourierSeeder.php', q~'cash_due' => '11.99',~, q~'cash_due' => '170000',~],
  ['database/seeders/CourierSeeder.php', q~'price' => '10.00',~, q~'price' => '150000',~],
  ['database/seeders/PartnerSeeder.php', q~'price' => '6.50',~, q~'price' => '52000',~],
  ['database/factories/ProductVariantFactory.php', q~fake()->randomFloat(2, 1, 50)~, q~fake()->numberBetween(10, 300) * 500~],
);

my %done;
sub backup {
  my ($file) = @_;
  return if $done{$file}++;
  make_path("$bk/" . dirname($file));
  copy("$root/$file", "$bk/$file");
}

for my $e (@edits) {
  my ($file, $old, $new) = @$e;
  my $path = "$root/$file";
  die "Fayl yo'q: $file\n" unless -f $path;
  open(my $in, '<:raw', $path) or die "O'qib bo'lmadi: $file\n";
  my $txt = do { local $/; <$in> };
  close $in;
  next if index($txt, $new) >= 0;
  die "Anchor topilmadi: $file => $old\n" if index($txt, $old) < 0;
  backup($file);
  my $pos = 0;
  while (($pos = index($txt, $old, $pos)) >= 0) {
    substr($txt, $pos, length($old), $new);
    $pos += length($new);
  }
  open(my $out, '>:raw', $path) or die "Yozib bo'lmadi: $file\n";
  print $out $txt;
  close $out;
}

my $seed = 'database/seeders/DatabaseSeeder.php';
open(my $sin, '<:raw', "$root/$seed") or die "O'qib bo'lmadi: $seed\n";
my $stxt = do { local $/; <$sin> };
close $sin;
my $count = 0;
$stxt =~ s{\['([^']+)', '(\d+\.\d\d)', (null|\d+)\]}{
  my ($n, $p, $d) = ($1, $2, $3);
  my $som = int($p * 8000 / 500 + 0.5) * 500;
  $count++;
  "['$n', '$som', $d]";
}ge;
if ($count > 0) {
  backup($seed);
  open(my $sout, '>:raw', "$root/$seed") or die "Yozib bo'lmadi: $seed\n";
  print $sout $stxt;
  close $sout;
}
print "Seed narxlari so'mga o'tdi: $count ta variant.\n";
print "Filament, model, seed va factory o'zgarishlari qo'llandi.\n";
EOF

ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

mkdir -p "$ROOT/tests/Feature"
cat > "$ROOT/tests/Feature/SomFilamentSeedTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\ProductVariant;
use Tests\TestCase;

class SomFilamentSeedTest extends TestCase
{
    public function test_discount_price_is_rounded_to_whole_som(): void
    {
        $exact = (new ProductVariant)->forceFill(['price' => '15000.00', 'discount_percentage' => 15]);
        $fraction = (new ProductVariant)->forceFill(['price' => '9999.00', 'discount_percentage' => 10]);

        $this->assertSame('12750.00', $exact->final_price);
        $this->assertSame('8999.00', $fraction->final_price);
    }

    public function test_filament_has_no_usd_money_columns_or_dollar_prefix(): void
    {
        $bad = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Filament')));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            $text = (string) file_get_contents($file->getPathname());

            if (str_contains($text, "money('USD')") || str_contains($text, "prefix('$')") || str_contains($text, "'$'.number_format")) {
                $bad[] = $file->getPathname();
            }
        }

        $this->assertSame([], $bad);
    }

    public function test_seeders_use_whole_som_prices(): void
    {
        $seed = (string) file_get_contents(database_path('seeders/DatabaseSeeder.php'));

        $this->assertDoesNotMatchRegularExpression("/'\d+\.\d\d', (null|\d+)\]/", $seed);
    }
}
EOF

LEFT="$(cd "$ROOT" && grep -rnE "money\('USD'\)|prefix\('\\\$'\)|'\\\$'\.number_format" app || true)"
if [ -n "$LEFT" ]; then echo "Qolgan joylar:"; echo "$LEFT"; else echo "app/ da USD yoki \$ qolmadi."; fi

echo
echo "T-S.5/6 tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan test --filter=SomFilamentSeedTest"
echo "  ./vendor/bin/sail artisan migrate:fresh --seed"
echo "  ./vendor/bin/sail artisan db:seed --class=CourierSeeder"
echo "  ./vendor/bin/sail artisan test"
echo "Eslatma: migrate:fresh bazani tozalaydi, faqat local muhitda."
