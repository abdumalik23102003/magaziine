#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

cat > "$ROOT/lang/uz/status.php" <<'EOF'
<?php

/* Buyurtma holatlari: yagona manba (sayt, Mini App, kuryer ilovasi, Filament va bot shu nomlarni ishlatadi). */
return [
    'pending' => 'Yangi',
    'confirmed' => 'Tasdiqlandi',
    'preparing' => 'Tayyorlanmoqda',
    'ready' => 'Tayyor',
    'assigned' => 'Kuryer tayinlandi',
    'on_the_way' => "Yo'lda",
    'arrived' => 'Kuryer yetib keldi',
    'delivered' => 'Yetkazildi',
    'completed' => 'Yakunlandi',
    'cancelled' => 'Bekor qilindi',
    'failed' => 'Yetkazilmadi',
];
EOF

cat > "$ROOT/lang/ru/status.php" <<'EOF'
<?php

/* Статусы заказа: единый источник (сайт, Mini App, курьерское приложение, Filament и бот). */
return [
    'pending' => 'Новый',
    'confirmed' => 'Подтверждён',
    'preparing' => 'Готовится',
    'ready' => 'Готов',
    'assigned' => 'Курьер назначен',
    'on_the_way' => 'В пути',
    'arrived' => 'Курьер прибыл',
    'delivered' => 'Доставлен',
    'completed' => 'Завершён',
    'cancelled' => 'Отменён',
    'failed' => 'Не доставлен',
];
EOF

cat > "$ROOT/lang/en/status.php" <<'EOF'
<?php

/* Order statuses: single source (storefront, Mini App, courier app, Filament and bot). */
return [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'preparing' => 'Preparing',
    'ready' => 'Ready',
    'assigned' => 'Courier assigned',
    'on_the_way' => 'On the way',
    'arrived' => 'Arrived',
    'delivered' => 'Delivered',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'failed' => 'Not delivered',
];
EOF

PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Basename qw(dirname);
use File::Path qw(make_path);
use File::Copy qw(copy);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

my @edits = (
  ['app/Enums/OrderStatus.php',
   qq~    public function label(): string\n    {\n        return match (\$this) {\n            self::Pending => 'Pending',~,
   qq~    public function label(): string\n    {\n        return (string) __('status.'.\$this->value);\n    }\n\n    /** Bot uchun belgi (rang o'rnida): Telegramda CSS yo'q. */\n    public function icon(): string\n    {\n        return match (\$this) {\n            self::Pending => '🕒',\n            self::Confirmed => '✅',\n            self::Preparing => '👨‍🍳',\n            self::Ready => '📦',\n            self::Assigned => '🛵',\n            self::OnTheWay => '🚚',\n            self::Arrived => '📍',\n            self::Delivered, self::Completed => '✅',\n            self::Cancelled => '❌',\n            self::Failed => '⚠️',\n        };\n    }\n\n    /** Eski ingliz nomlari: faqat ma'lumot uchun, yagona manba status.php (lang papkasida). */\n    private function legacyLabel(): string\n    {\n        return match (\$this) {\n            self::Pending => 'Pending',~],
  ['app/Enums/OrderStatus.php',
   q~self::Confirmed, self::Preparing => 'info',~,
   q~self::Confirmed, self::Preparing, self::Ready => 'info',~],
  ['app/Enums/OrderStatus.php',
   q~self::Ready, self::Assigned, self::OnTheWay => 'primary',~,
   q~self::Assigned, self::OnTheWay => 'primary',~],

  ['app/Services/Telegram/Bot/OrderScreen.php',
   q~$c->t('status.'.$order->status->value)~,
   q~$order->status->icon().' '.$order->status->label()~],

  ['app/Http/Controllers/Courier/OrderController.php',
   q~__('courier.status.'.$updated->status->value)~,
   q~$updated->status->label()~],
  ['resources/views/courier/order.blade.php',
   q~<b>{{ __('courier.status.'.$order->status->value) }}</b>~,
   q~<b class="status status-{{ $order->status->value }}">{{ $order->status->label() }}</b>~],
  ['resources/views/courier/_now.blade.php',
   q~<span class="muted small">{{ __('courier.status.'.$order->status->value) }}</span>~,
   q~<span class="small status status-{{ $order->status->value }}">{{ $order->status->label() }}</span>~],
  ['resources/views/courier/_order-card.blade.php',
   q~<span class="muted small">{{ __('courier.status.'.$order->status->value) }}</span>~,
   q~<span class="small status status-{{ $order->status->value }}">{{ $order->status->label() }}</span>~],
);

my %done;
for my $e (@edits) {
  my ($file, $old, $new) = @$e;
  my $path = "$root/$file";
  die "Fayl yo'q: $file\n" unless -f $path;
  open(my $in, '<:raw', $path) or die "O'qib bo'lmadi: $file\n";
  my $txt = do { local $/; <$in> };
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
print "Holat nomlari va ranglari yagona manbaga o'tdi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

if ! grep -qF "status-yagona" "$ROOT/public/css/courier.css"; then
  mkdir -p "$BK/public/css"
  cp "$ROOT/public/css/courier.css" "$BK/public/css/courier.css"
  cat >> "$ROOT/public/css/courier.css" <<'EOF'

/* status-yagona: tma.css bilan bir xil ranglar */
.status { font-weight: 700; }
.status-pending { color: #d99a00; }
.status-confirmed, .status-preparing, .status-ready { color: #3b9eff; }
.status-assigned, .status-on_the_way { color: #6c7bff; }
.status-arrived { color: #e07b00; }
.status-delivered, .status-completed { color: #2fb36b; }
.status-failed, .status-cancelled { color: #e5484d; }
EOF
fi

cat > "$ROOT/tests/Feature/StatusUnifiedTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use Tests\TestCase;

class StatusUnifiedTest extends TestCase
{
    public function test_every_status_has_a_name_in_all_locales(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (OrderStatus::cases() as $status) {
                $this->assertNotSame('status.'.$status->value, $status->label(), "{$locale}: {$status->value}");
                $this->assertNotSame('', $status->label());
            }
        }
    }

    public function test_label_follows_the_locale(): void
    {
        app()->setLocale('uz');
        $this->assertSame('Yangi', OrderStatus::Pending->label());
        $this->assertSame("Yo'lda", OrderStatus::OnTheWay->label());

        app()->setLocale('ru');
        $this->assertSame('Готов', OrderStatus::Ready->label());

        app()->setLocale('en');
        $this->assertSame('Not delivered', OrderStatus::Failed->label());
    }

    public function test_bot_and_courier_use_the_same_name_as_the_enum(): void
    {
        $bot = (string) file_get_contents(app_path('Services/Telegram/Bot/OrderScreen.php'));
        $this->assertStringNotContainsString("t('status.", $bot);
        $this->assertStringContainsString('->status->label()', $bot);

        foreach (['order', '_now', '_order-card'] as $view) {
            $text = (string) file_get_contents(resource_path("views/courier/{$view}.blade.php"));
            $this->assertStringNotContainsString("courier.status.", $text, $view);
        }
    }

    public function test_every_status_has_a_color_in_both_apps(): void
    {
        foreach (['tma.css', 'courier.css'] as $file) {
            $css = (string) file_get_contents(public_path('css/'.$file));

            foreach (OrderStatus::cases() as $status) {
                $this->assertStringContainsString('.status-'.$status->value, $css, "{$file}: {$status->value}");
            }
        }
    }

    public function test_filament_colors_match_the_app_groups(): void
    {
        $this->assertSame('info', OrderStatus::Ready->getColor());
        $this->assertSame('info', OrderStatus::Preparing->getColor());
        $this->assertSame('primary', OrderStatus::OnTheWay->getColor());
        $this->assertSame('success', OrderStatus::Completed->getColor());
        $this->assertSame('danger', OrderStatus::Failed->getColor());
    }

    public function test_icon_exists_for_every_status(): void
    {
        foreach (OrderStatus::cases() as $status) {
            $this->assertNotSame('', $status->icon());
        }
    }
}
EOF

echo
echo "TU.4 tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=StatusUnifiedTest"
echo "  ./vendor/bin/sail artisan test --filter=OrderStatus"
echo "  ./vendor/bin/sail artisan test --filter=Courier"
echo "  ./vendor/bin/sail artisan test --filter=TelegramBot"
echo "Eslatma: eski testlarda 'Kutilmoqda', 'Processing', 'Topshirildi' kabi holat matnlari bo'lsa, yangi nomga moslang (yoki menga yuboring)."
